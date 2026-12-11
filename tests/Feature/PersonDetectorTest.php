<?php

namespace Tests\Feature;

use App\Enums\CanalIdentityMode;
use App\Models\AiUsage;
use App\Models\Canal;
use App\Models\Person;
use App\Models\PersonAlias;
use App\Models\Post;
use App\Models\Setting;
use App\Services\Persons\CanalPersonSync;
use App\Services\Persons\PersonDetector;
use App\Services\PostSummarizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Responses\Chat\CreateResponse;
use Tests\TestCase;

class PersonDetectorTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $name, array $attributes = []): Person
    {
        [$first, $last] = explode(' ', $name, 2);

        return Person::create($attributes + [
            'first_name' => $first,
            'last_name' => $last,
            'name' => $name,
            'normalized_name' => Person::normalize($name),
            'slug' => \Illuminate\Support\Str::slug($name),
        ]);
    }

    private function detect(Post $post, bool $ai = true): array
    {
        return app(PersonDetector::class)->detect($post, $ai);
    }

    public function test_meno_v_nazve_aj_v_inom_poradi(): void
    {
        $person = $this->person('Daniel Pastirčák');

        $this->assertSame([$person->id => 'title'], $this->detect(Post::factory()->create(['title' => 'Daniel Pastirčák: Štedrosť'])));
        $this->assertSame([$person->id => 'title'], $this->detect(Post::factory()->create(['title' => 'Homília – Pastircak Daniel'])));
        $this->assertDatabaseHas('person_post', ['person_id' => $person->id, 'source' => 'title', 'confidence' => 90]);
    }

    public function test_sklonovane_meno_a_ina_podoba_v_popise(): void
    {
        $halko = $this->person('Jozef Haľko');
        $elko = $this->person('Ivan Eľko');
        PersonAlias::create(['person_id' => $elko->id, 'name' => 'Ivana Eľka']);

        $post = Post::factory()->create(['title' => 'Nedeľná kázeň', 'body' => '<p>Kázeň biskupa Jozefa Haľka v Bratislave.</p>']);
        $this->assertSame([$halko->id => 'description'], $this->detect($post));

        $post = Post::factory()->create(['title' => 'Milí moji...', 'body' => '<p>Nedeľný príhovor generálneho biskupa ECAV Ivana Eľka</p>']);
        $this->assertSame([$elko->id => 'description'], $this->detect($post));
    }

    public function test_meno_v_riadku_s_odkazom(): void
    {
        $kodet = $this->person('Vojtěch Kodet');

        $post = Post::factory()->create(['title' => 'Milosrdný Ježíš', 'body' => 'Duchovní obnova s P. Vojtěchem Kodetem (5. promluva) www.vojtechkodet.cz.']);
        $this->assertSame([$kodet->id => 'description'], $this->detect($post));
    }

    public function test_riadok_opakovany_pod_kazdym_videom_kanala_sa_ignoruje(): void
    {
        $this->person('Alois Boháček');
        $canal = Canal::factory()->create();
        $footer = 'Kazatel sboru: Alois Boháček';
        Post::factory()->count(2)->create(['canal_id' => $canal->id, 'body' => "<p>Iná téma</p><p>{$footer}</p>"]);

        $post = Post::factory()->create(['canal_id' => $canal->id, 'title' => 'Bohoslužba', 'body' => "<p>Téma: Viera</p><p>{$footer}</p>"]);

        $this->assertSame([], $this->detect($post));
        $this->assertNotNull($post->fresh()->persons_checked_at);
    }

    public function test_osobny_kanal_bez_ineho_mena(): void
    {
        $canal = Canal::factory()->create(['slug' => 'pastircak-daniel', 'identity_mode' => CanalIdentityMode::Personal]);
        $person = $this->person('Daniel Pastirčák', ['canal_id' => $canal->id]);

        $this->assertSame([$person->id => 'canal'], $this->detect(Post::factory()->create(['canal_id' => $canal->id, 'title' => 'Štedrosť'])));
    }

    public function test_vylucenemu_kanalu_sa_osoba_kanala_nepriradi(): void
    {
        $canal = Canal::factory()->create(['slug' => 'kuffa-marian', 'identity_mode' => CanalIdentityMode::Personal]);
        $this->person('Marián Kuffa', ['canal_id' => $canal->id]);

        $this->assertSame([], $this->detect(Post::factory()->create(['canal_id' => $canal->id, 'title' => 'Genghis Khan war'])));
    }

    public function test_prispevok_s_osobou_sa_uz_nemeni(): void
    {
        $person = $this->person('Daniel Pastirčák');
        $other = $this->person('Ján Buc');
        $post = Post::factory()->create(['title' => 'Ján Buc a hosť']);
        $person->posts()->attach($post->id, ['source' => 'review', 'confidence' => 85]);

        $this->assertSame([], $this->detect($post));
        $this->assertDatabaseMissing('person_post', ['person_id' => $other->id]);
    }

    public function test_priezvisko_s_oslovenim_alebo_prezyvkou_v_nazve(): void
    {
        $kodet = $this->person('Vojtěch Kodet');
        $zsolnai = $this->person('Pavol Zsolnai');
        $rusnak = $this->person('Peter Rusnák');

        $this->assertSame([$kodet->id => 'title'], $this->detect(Post::factory()->create(['title' => 'O. Kodet - Prečo sa mám modliť?'])));
        $this->assertSame([$zsolnai->id => 'title'], $this->detect(Post::factory()->create(['title' => 'Takí, ako my • Pasho Zsolnai • 5.7.2020'])));
        $this->assertSame([$rusnak->id => 'title'], $this->detect(Post::factory()->create(['title' => 'Liturgia s vladykom P. Rusnákom z Katedrály'])));
    }

    public function test_oslovenie_bez_medzery_iniciala_a_farar(): void
    {
        $kuffa = $this->person('Marián Kuffa');

        foreach ([
            'O.Kuffa - kázeň PRUSKÉ 9.6.2018',
            'Kázeň o.Kuffu - Hrdí na rodinu',
            'O.KUFFA - Čo je vlastne advent?',
            'M.Kuffa, kázeň v Piešťanoch',
            'Boží prorok M. Kuffa pozýva na modlitbu',
            'Farár Kuffa vysvetľuje LGBTI a gender agendu',
            'o kuffa prednaška 2 zakotvený vo viere',
            'Páter-Kuffa---kňaz',
            'Sermon by father Kuffa',
            'O M Kuffa Studnička Pozba prednáška',
        ] as $title) {
            $this->assertSame([$kuffa->id => 'title'], $this->detect(Post::factory()->create(['title' => $title])), $title);
        }
    }

    public function test_oslovenie_pred_beznym_slovom_nie_je_meno(): void
    {
        $this->person('Tomáš Surovec');
        $this->person('Marián Kuffa');

        foreach ([
            'Može syn zbiť otca, keď je otec surovec? - Kázeň v Roškovciach',
            'A Kuffa nič nepovedal',
            'K. Kuffa o politike',
        ] as $title) {
            $this->assertSame([], $this->detect(Post::factory()->create(['title' => $title])), $title);
        }
    }

    public function test_samotne_priezvisko_neprida_inu_osobu(): void
    {
        $this->person('Adam Cook');
        $this->person('Radovan Mikula');
        $this->person('Rastislav Samsely');
        $this->person('Jozef Gora');
        $this->person('Stanislav Žiška');

        foreach ([
            'Amanda Cook - Tree of Life',                        // iné krstné meno
            'Svätá omša z Konkatedrály Sv. Mikuláša v Prešove',  // krstné meno v páde
            'Števka Samselyová: Hrdinovia viery',                // ženský tvar
            'Spomienka na Sv. Gorazda',                           // svätý
            'AKO ZÍSKAŤ POKOJ',                                   // verzálky
        ] as $title) {
            $this->assertSame([], $this->detect(Post::factory()->create(['title' => $title])), $title);
        }
    }

    public function test_dlhsie_priezvisko_nie_je_sklonovany_tvar_kratsieho(): void
    {
        $this->person('Pavol Huda');
        $this->person('Martin Jara');

        foreach (['Pavol Hudák Homília', 'o. Martin Jarábek', 'Homília – Hudák Pavol', 'Páter Hudák'] as $title) {
            $this->assertSame([], $this->detect(Post::factory()->create(['title' => $title])), $title);
        }
    }

    public function test_pady_priezviska_a_manzelia_v_mnoznom_cisle(): void
    {
        $steiner = $this->person('Michal Steiner');
        $zsolnai = $this->person('Pavol Zsolnai');

        foreach (['Michal Steinerovci', 'S Michalom Steinerom', 'Dom Michala Steinerovho'] as $title) {
            $this->assertSame([$steiner->id => 'title'], $this->detect(Post::factory()->create(['title' => $title])), $title);
        }
        $this->assertSame([$zsolnai->id => 'title'], $this->detect(Post::factory()->create(['title' => 'Kázeň Pavla / Pavol Zsolnaiho slovo'])));
    }

    public function test_ozdobne_pismena_v_popise(): void
    {
        $person = $this->person('Jana Sedláková');
        $post = Post::factory()->create(['title' => 'Minikonferencia', 'body' => '<p>Naši hostia: 𝗝𝗮𝗻𝗮 𝗦𝗲𝗱𝗹𝗮́𝗸𝗼𝘃𝗮́</p>']);

        $this->assertSame([$person->id => 'description'], $this->detect($post));
    }

    public function test_popis_len_s_menom_plati_aj_ked_sa_opakuje(): void
    {
        $person = $this->person('Festus Nsoha');
        $canal = Canal::factory()->create();
        Post::factory()->count(2)->create(['canal_id' => $canal->id, 'body' => '<p>Festus Nsoha</p>']);

        $post = Post::factory()->create(['canal_id' => $canal->id, 'title' => 'Sunday meeting', 'body' => '<p>Festus Nsoha</p>']);

        $this->assertSame([$person->id => 'description'], $this->detect($post));
    }

    public function test_autor_piesne_vo_videu_nevystupuje(): void
    {
        $this->person('Pavel Helan');
        $post = Post::factory()->create(['title' => 'Ranné zamyslenie', 'body' => '<p>Pieseň: Buď se mnou (Pavel Helan)</p><p>Hudba a text: Pavel Helan</p>']);

        $this->assertSame([], $this->detect($post));
    }

    public function test_ai_meno_v_opacnom_poradi_nezalozi_duplicitu(): void
    {
        config(['openai.api_key' => 'test-key']);
        Setting::set(PersonDetector::SETTING_ENABLED, 1);
        Setting::set(PostSummarizer::SETTING_LIMIT, 0);
        $existing = $this->person('Berta Csongor');
        OpenAI::fake([CreateResponse::fake([
            'choices' => [['message' => ['content' => '{"speakers": ["Csongor Berta"]}']]],
        ])]);

        $this->assertSame([$existing->id => 'ai'], $this->detect(Post::factory()->create(['title' => 'Svedectvo', 'body' => '<p>Hosť večera.</p>'])));
        $this->assertSame(1, Person::count());
    }

    public function test_sklonovane_meno_s_vypadnutou_samohlaskou(): void
    {
        $rusnak = $this->person('Peter Rusnák');
        $hudak = $this->person('Pavol Hudák');

        $detector = app(PersonDetector::class);
        $this->assertSame([$rusnak->id], $detector->match('Mladí sa stretli s vladykom Petrom Rusnákom'));
        $this->assertSame([$hudak->id], $detector->match('Rozhovor Pavla Hudáka'));
        $this->assertSame([], $detector->match('Svedectvo: Petra Rusnáková'));
    }

    public function test_ai_skratene_meno_nezalozi_duplicitu_a_papeza_vynecha(): void
    {
        config(['openai.api_key' => 'test-key']);
        Setting::set(PersonDetector::SETTING_ENABLED, 1);
        Setting::set(PostSummarizer::SETTING_LIMIT, 0);
        $canal = Canal::factory()->create();
        $benjamin = $this->person('Benjamin Kroeske');
        $benjamin->posts()->attach(Post::factory()->create(['canal_id' => $canal->id])->id, ['source' => 'title', 'confidence' => 90]);
        OpenAI::fake([CreateResponse::fake([
            'choices' => [['message' => ['content' => '{"speakers": ["Ben Kroeske", "Lev XIV"]}']]],
        ])]);

        $post = Post::factory()->create(['canal_id' => $canal->id, 'title' => 'Večer s hosťom', 'body' => '<p>Príďte.</p>']);

        $this->assertSame([$benjamin->id => 'ai'], $this->detect($post));
        $this->assertSame(1, Person::count());
    }

    public function test_recnik_z_casovej_znacky_sa_zalozi_aj_pri_znamej_osobe(): void
    {
        DB::table('first_names')->insert([
            ['name' => 'Filip', 'count' => 100],
            ['name' => 'Berta', 'count' => 100],
        ]);
        $barkoci = $this->person('Alexander Barkóci');
        $post = Post::factory()->create(['title' => 'Alexander Barkóci: kázeň', 'body' => implode('', [
            '<p>00:00 - úvod</p>',
            '<p>01:11 - Filip Morháč - svedectvo</p>',
            '<p>17:14 - Csongor Berta - svedectvo 28:44 - Svedectvo: Filip Morháč.</p>',
            '<p>40:00 - Alexander Bakóci - kázanie</p>',
            '<p>50:00 - Modlitba Chvál - svedectvo</p>',
            '<p>55:00 - Svedectvo Mirjany Soldo</p>',
        ])]);

        $found = $this->detect($post);

        $morhac = Person::where('name', 'Filip Morháč')->firstOrFail();
        $csongor = Person::where('name', 'Csongor Berta')->firstOrFail();
        $this->assertSame([$barkoci->id => 'title', $morhac->id => 'description', $csongor->id => 'description'], $found);
        $this->assertSame(3, Person::count());
    }

    public function test_casova_znacka_doplni_osobu_aj_starsiemu_videu(): void
    {
        DB::table('first_names')->insert(['name' => 'Marek', 'count' => 100]);
        $barkoci = $this->person('Alexander Barkóci');
        $post = Post::factory()->create(['body' => '<p>00:27 - Marek Koiš - svedectvo</p>']);
        $barkoci->posts()->attach($post->id, ['source' => 'title', 'confidence' => 90]);

        $detector = app(PersonDetector::class);
        $this->assertCount(1, $detector->addTimestampSpeakers($post));
        $this->assertSame([], $detector->addTimestampSpeakers($post));
        $this->assertSame(2, DB::table('person_post')->where('post_id', $post->id)->count());
    }

    public function test_ai_doplni_hosta_ked_pravidla_nasli_len_meno_v_popise(): void
    {
        config(['openai.api_key' => 'test-key']);
        Setting::set(PersonDetector::SETTING_ENABLED, 1);
        Setting::set(PostSummarizer::SETTING_LIMIT, 0);
        $moderator = $this->person('Jana Trávníčková');
        $slovak = $this->person('Július Slovák');
        OpenAI::fake([CreateResponse::fake([
            'choices' => [['message' => ['content' => '{"speakers": ["Jana Trávníčková", "Julo Slovák", "Magnus Barrow"]}']]],
        ])]);

        $post = Post::factory()->create(['title' => 'Dá sa vyriešiť hlad?', 'body' => '<p>Hosť Magnus Barrow. Moderuje Jana Trávníčková, hudba Július Slovák.</p>']);
        $found = $this->detect($post);

        $barrow = Person::where('name', 'Magnus Barrow')->firstOrFail();
        $this->assertEquals([$moderator->id => 'description', $slovak->id => 'description', $barrow->id => 'ai'], $found);
        $this->assertSame(3, Person::count());
    }

    public function test_ai_sa_nepyta_ked_je_meno_v_nazve(): void
    {
        config(['openai.api_key' => 'test-key']);
        Setting::set(PersonDetector::SETTING_ENABLED, 1);
        Setting::set(PostSummarizer::SETTING_LIMIT, 0);
        $this->person('Ján Buc');
        $fake = OpenAI::fake([]);

        $this->detect(Post::factory()->create(['title' => 'Ján Buc: kázeň']));
        $fake->assertNothingSent();
    }

    public function test_opakovana_kontrola_priradi_stare_videa_podla_nazvu(): void
    {
        $post = Post::factory()->create(['title' => 'EVANJELIUM NA DNES: VLADYKA JONÁŠ MAXIM', 'body' => '<p>Káže Ján Buc.</p>']);
        DB::table('posts')->where('id', $post->id)->update(['persons_checked_at' => now()]);
        $maxim = $this->person('Jonáš Maxim');
        $buc = $this->person('Ján Buc');

        $this->artisan('persons:detect', ['--recheck' => true])->assertSuccessful();

        $this->assertDatabaseHas('person_post', ['post_id' => $post->id, 'person_id' => $maxim->id, 'source' => 'title']);
        // Popis starých videí sa pri opakovanej kontrole nepoužíva.
        $this->assertDatabaseMissing('person_post', ['post_id' => $post->id, 'person_id' => $buc->id]);
    }

    public function test_riadok_s_recnikom_plati_aj_ked_sa_opakuje(): void
    {
        $preacher = $this->person('Alois Boháček');
        $footer = $this->person('Peter Pastier');
        $canal = Canal::factory()->create();
        $body = '<p>Káže: Alois Boháček</p><p>Správcom zboru je Peter Pastier.</p>';
        $old = Post::factory()->create(['canal_id' => $canal->id, 'title' => 'Bohoslužba', 'body' => $body]);
        $post = Post::factory()->create(['canal_id' => $canal->id, 'title' => 'Biblická hodina', 'body' => $body]);
        Post::factory()->create(['canal_id' => $canal->id, 'title' => 'Modlitby', 'body' => $body]);

        $this->assertSame([$preacher->id => 'description'], $this->detect($post, false));
        $this->assertSame([$preacher->id], app(PersonDetector::class)->addLabeledSpeakers($old));
        $this->assertDatabaseMissing('person_post', ['person_id' => $footer->id]);
    }

    public function test_ai_rodinu_priradi_znamej_osobe_a_nezalozi_novu(): void
    {
        $michal = $this->person('Michal Steiner');
        Setting::set(PersonDetector::SETTING_ENABLED, true);
        config(['openai.api_key' => 'test']);
        OpenAI::fake([CreateResponse::fake(['choices' => [['message' => ['content' => '{"speakers": ["Michal Steinerovci", "Ján Neznámovci"]}']]]])]);

        $this->assertSame([$michal->id => 'ai'], $this->detect(Post::factory()->create(['title' => 'Rozhovor o manželstve'])));
        $this->assertSame(1, Person::count());
    }

    public function test_ai_je_predvolene_vypnuta(): void
    {
        config(['openai.api_key' => 'test-key']);
        $fake = OpenAI::fake([]);

        $this->assertSame([], $this->detect(Post::factory()->create(['title' => 'Kázeň', 'body' => '<p>Káže brat Novák.</p>'])));
        $fake->assertNothingSent();
    }

    public function test_ai_najde_recnika_a_zalozi_neovereneho(): void
    {
        config(['openai.api_key' => 'test-key']);
        Setting::set(PersonDetector::SETTING_ENABLED, 1);
        Setting::set(PostSummarizer::SETTING_LIMIT, 0);
        $existing = $this->person('Ján Buc');
        OpenAI::fake([CreateResponse::fake([
            'choices' => [['message' => ['content' => '{"speakers": ["Ján Buc", "Peter Novák", "Ježiš"]}']]],
        ])]);

        $post = Post::factory()->create(['title' => 'Večer chvál', 'body' => '<p>Slovom poslúžia hostia.</p>']);
        $found = $this->detect($post);

        $novak = Person::where('name', 'Peter Novák')->firstOrFail();
        $this->assertSame([$existing->id => 'ai', $novak->id => 'ai'], $found);
        $this->assertNull($novak->verified_at);
        $this->assertSame(1, AiUsage::where('feature', PersonDetector::FEATURE)->where('post_id', $post->id)->count());
    }

    public function test_prikaz_spracuje_len_nove_a_prepocita_kanaly(): void
    {
        $person = $this->person('Erik Matej');
        $zbor = Canal::factory()->create(['identity_mode' => CanalIdentityMode::Organization]);
        $posts = Post::factory()->count(5)->create(['canal_id' => $zbor->id, 'title' => 'Erik Matej: kázeň']);
        $old = Post::factory()->create(['title' => 'Erik Matej: staršia']);
        DB::table('posts')->where('id', $old->id)->update(['persons_checked_at' => now()]);

        $this->artisan('persons:detect', ['--no-ai' => true])->assertSuccessful();

        $this->assertSame(5, DB::table('person_post')->where('person_id', $person->id)->count());
        $this->assertDatabaseMissing('person_post', ['post_id' => $old->id]);
        $this->assertDatabaseHas('canal_person', ['person_id' => $person->id, 'canal_id' => $zbor->id, 'source' => 'derived', 'posts_count' => 5]);
    }

    public function test_odvodena_vazba_zanikne_pod_hranicou_a_rucna_ostane(): void
    {
        $person = $this->person('Erik Matej');
        $zbor = Canal::factory()->create();
        $iny = Canal::factory()->create();
        $person->canals()->attach($zbor->id, ['source' => 'derived', 'posts_count' => 9]);
        $person->canals()->attach($iny->id, ['source' => 'manual', 'posts_count' => 0]);

        app(CanalPersonSync::class)->rebuild();

        $this->assertDatabaseMissing('canal_person', ['canal_id' => $zbor->id]);
        $this->assertDatabaseHas('canal_person', ['canal_id' => $iny->id, 'source' => 'manual']);
    }

    public function test_sitemap_osob(): void
    {
        $person = $this->person('Daniel Pastirčák');
        $person->posts()->attach(Post::factory()->create(['published_at' => now()])->id, ['source' => 'title', 'confidence' => 90]);
        $this->person('Bez Videí');

        $this->get('/sitemap-osoby.xml')
            ->assertOk()
            ->assertSee(route('person.show', $person), false)
            ->assertDontSee('bez-videi');
        $this->get('/sitemap.xml')->assertSee(route('sitemap.persons'), false);
    }

    public function test_zenske_priezvisko_bez_ova_sa_napoji_na_existujucu_osobu_a_ulozi_alias(): void
    {
        $person = $this->person('Katarína Jurová');
        $post = Post::factory()->create([
            'title' => 'Večer chvál',
            'body' => "00:05 - Katarína Jura - svedectvo",
        ]);

        $found = $this->detect($post, ai: false);

        $this->assertSame([$person->id => 'description'], $found);
        $this->assertSame(1, Person::count());
        $this->assertDatabaseHas('person_aliases', [
            'person_id' => $person->id,
            'normalized_name' => 'katarina jura',
        ]);
    }

    public function test_domacky_tvar_mena_sa_napoji_na_existujucu_osobu_a_ulozi_alias(): void
    {
        $person = $this->person('Marián Čaučík');
        $post = Post::factory()->create([
            'title' => 'Diskusia',
            'body' => "01:10 - Maroš Čaučík - svedectvo",
        ]);

        $found = $this->detect($post, ai: false);

        $this->assertSame([$person->id => 'description'], $found);
        $this->assertSame(1, Person::count());
        $this->assertDatabaseHas('person_aliases', [
            'person_id' => $person->id,
            'normalized_name' => 'maros caucik',
        ]);
    }

    public function test_ine_krstne_meno_sa_nespoji_cez_koncovku_ova(): void
    {
        $peter = $this->person('Peter Novák');
        DB::table('first_names')->insert(['name' => 'Petra', 'count' => 100]);
        $post = Post::factory()->create([
            'title' => 'Svedectvá',
            'body' => "01:10 - Petra Nováková - svedectvo",
        ]);

        $found = $this->detect($post, ai: false);

        $this->assertArrayNotHasKey($peter->id, $found);
        $this->assertSame(2, Person::count());
    }
}
