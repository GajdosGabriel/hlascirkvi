<?php

namespace Tests\Feature;

use App\Models\Canal;
use App\Models\Comment;
use App\Models\PendingComment;
use App\Models\PendingPrayer;
use App\Models\Post;
use App\Models\Prayer;
use App\Models\User;
use App\Notifications\Comments\ConfirmComment;
use App\Notifications\Comments\CreatedNewComment;
use App\Services\UserActivation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Komentár bez overenej adresy čaká v `pending_comments`, kým autor
 * nepotvrdí e-mail. Do `users` sa nezapisuje nič, kým adresa nie je overená.
 */
class PendingCommentTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->owner = User::factory()->create();
        $canal = Canal::factory()->create();
        $this->owner->canals()->attach($canal);
        $this->owner->update(['canal_id' => $canal->id]);

        $this->post = Post::factory()->create(['canal_id' => $canal->id]);
    }

    private function anonymousComment(string $email = 'navstevnik@example.com'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/api/posts/{$this->post->id}/comments", [
            'body' => 'Komentár od návštevníka.',
            'email' => $email,
            'form_ts' => $this->humanStamp(),
        ]);
    }

    private function tokenFor(PendingComment $pending): string
    {
        $token = null;

        Notification::assertSentTo($pending, ConfirmComment::class, function ($n) use (&$token) {
            $token = (fn () => $this->token)->call($n);

            return true;
        });

        return $token;
    }

    public function test_potvrdenie_zalozi_overeny_ucet_a_zverejni(): void
    {
        $this->anonymousComment()->assertAccepted();
        Notification::assertNothingSentTo($this->owner, CreatedNewComment::class);

        $token = $this->tokenFor(PendingComment::sole());

        $this->get(route('comments.confirm', $token))->assertRedirect($this->post->path());

        $user = User::whereEmail('navstevnik@example.com')->sole();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, PendingComment::count());

        $comment = Comment::sole();
        $this->assertSame($user->id, (int) $comment->user_id);
        $this->assertSame($this->post->id, (int) $comment->commentable_id);
        Notification::assertSentTo($this->owner, CreatedNewComment::class);
    }

    public function test_komentar_bez_mena_sa_podpise_navstevnik_a_nezalozi_kanal(): void
    {
        $this->anonymousComment('gabriel.gajdos@example.com')->assertAccepted();
        $this->get(route('comments.confirm', $this->tokenFor(PendingComment::sole())));

        $user = User::whereEmail('gabriel.gajdos@example.com')->sole();
        $this->assertSame(User::DEFAULT_NAME, $user->first_name);
        $this->assertSame(0, $user->canals()->count());
        $this->getJson("/api/posts/{$this->post->id}/comments")
            ->assertJsonPath('0.user_name', User::DEFAULT_NAME);
    }

    public function test_meno_z_formulara_sa_pouzije_pre_ucet_aj_kanal(): void
    {
        $this->postJson("/api/posts/{$this->post->id}/comments", [
            'body' => 'Komentár od návštevníka.',
            'email' => 'peter@example.com',
            'user_name' => '  peter <b>novák</b> ',
            'form_ts' => $this->humanStamp(),
        ])->assertAccepted();
        $this->get(route('comments.confirm', $this->tokenFor(PendingComment::sole())));

        $user = User::whereEmail('peter@example.com')->sole();
        $this->assertSame(['Peter', 'Novák'], [$user->first_name, $user->last_name]);
        $this->assertSame('Novák Peter', $user->canals()->sole()->title);
    }

    public function test_meno_doplni_ucet_bez_mena_ale_existujuce_neprepise(): void
    {
        $nameless = User::factory()->create(['first_name' => User::DEFAULT_NAME, 'last_name' => '']);
        $named = User::factory()->create(['first_name' => 'Anna', 'last_name' => '']);
        $activation = app(UserActivation::class);

        $activation->verifiedUserFor($nameless->email, 'Mária');
        $activation->verifiedUserFor($named->email, 'Cudzie Meno');

        $this->assertSame('Mária', $nameless->fresh()->first_name);
        $this->assertSame(1, $nameless->canals()->count());
        $this->assertSame('Anna', $named->fresh()->first_name);
    }

    public function test_adresa_existujuceho_uctu_caka_na_potvrdenie(): void
    {
        $user = User::factory()->create(['email' => 'overeny@example.com']);

        $this->anonymousComment('overeny@example.com')->assertAccepted();
        $this->assertSame(0, Comment::count());

        $this->get(route('comments.confirm', $this->tokenFor(PendingComment::sole())));

        $this->assertSame($user->id, (int) Comment::sole()->user_id);
        $this->assertSame(1, User::whereEmail('overeny@example.com')->count());
    }

    public function test_prihlaseny_overeny_komentuje_hned(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson("/api/posts/{$this->post->id}/comments", ['body' => 'Komentár prihláseného.'])
            ->assertCreated();

        $this->assertSame(1, Comment::count());
        $this->assertSame(0, PendingComment::count());
    }

    public function test_prihlaseny_neovereny_caka(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $this->actingAs($user)
            ->postJson("/api/posts/{$this->post->id}/comments", ['body' => 'Komentár neovereného.'])
            ->assertAccepted();

        $this->assertSame(0, Comment::count());
        $this->assertSame($user->email, PendingComment::sole()->email);
    }

    public function test_potvrdenie_zverejni_aj_modlitbu_s_tou_istou_adresou(): void
    {
        $this->anonymousComment();
        $this->postJson('/api/prayers', [
            'title' => 'Prosba o zdravie',
            'body' => 'Modlite sa prosím za moju rodinu.',
            'email' => 'navstevnik@example.com',
            'form_ts' => $this->humanStamp(),
        ]);

        $this->get(route('comments.confirm', $this->tokenFor(PendingComment::sole())));

        $this->assertSame(1, Comment::count());
        $this->assertSame(1, Prayer::count());
        $this->assertSame(0, PendingPrayer::count());
    }

    public function test_odpoved_na_zmazany_komentar_ostane_hlavnym(): void
    {
        $parent = $this->post->comments()->create(['body' => 'Hlavný', 'user_id' => $this->owner->id]);

        $this->postJson("/api/posts/{$this->post->id}/comments", [
            'body' => 'Odpoveď návštevníka.',
            'email' => 'navstevnik@example.com',
            'parent_id' => $parent->id,
            'form_ts' => $this->humanStamp(),
        ])->assertAccepted();

        $parent->delete();

        $this->get(route('comments.confirm', $this->tokenFor(PendingComment::sole())));

        $this->assertNull(Comment::where('body', 'Odpoveď návštevníka.')->sole()->parent_id);
    }

    public function test_oznamenie_dostanu_vsetci_spravcovia_kanala_okrem_autora_a_oslovenych(): void
    {
        $canal = $this->post->canal;
        // Správca, ktorý má aktívny iný kanál — cez Canal::user() by nič nedostal.
        $coAdmin = User::factory()->create();
        $coAdmin->canals()->attach($canal);
        $coAdmin->update(['canal_id' => Canal::factory()->create()->id]);
        $replier = User::factory()->create();
        $replier->canals()->attach($canal);
        $author = User::factory()->create();
        $author->canals()->attach($canal);
        $outsider = User::factory()->create(['canal_id' => $canal->id]);

        $parent = $this->post->comments()->create(['body' => 'Hlavný', 'user_id' => $replier->id]);

        app(\App\Services\PendingConfirmation::class)->publishComment($this->post, $author, [
            'body' => 'Odpoveď správcu.', 'parent_id' => $parent->id,
        ]);

        Notification::assertSentToTimes($this->owner, CreatedNewComment::class, 1);
        Notification::assertSentToTimes($coAdmin, CreatedNewComment::class, 1);
        Notification::assertSentTo($replier, \App\Notifications\Comments\RepliedToComment::class);
        Notification::assertNotSentTo($replier, CreatedNewComment::class);
        Notification::assertNotSentTo($author, CreatedNewComment::class);
        Notification::assertNotSentTo($outsider, CreatedNewComment::class);
    }
}
