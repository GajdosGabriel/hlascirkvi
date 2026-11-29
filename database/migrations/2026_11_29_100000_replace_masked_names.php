<?php

use App\Models\Canal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Koniec maskovaných mien z e-mailu („P•••8“): komentár bez registrácie má
 * pole Meno a uložené masky nahradí „Návštevník“. down() masky neobnovuje.
 */
return new class extends Migration
{
    private const NAME = 'Návštevník';

    /** Presne tvar, ktorý maska vytvárala: najviac jeden znak z každej strany. */
    private const MASK = '[\p{L}\p{N}._+\-]?•••[\p{L}\p{N}._+\-]?';

    public function up(): void
    {
        Schema::table('pending_comments', function (Blueprint $table) {
            $table->string('user_name', 100)->nullable()->after('email');
        });

        $whole = '/^'.self::MASK.'$/u';

        foreach (DB::table('users')->where('first_name', 'like', '%•••%')->get(['id', 'first_name', 'last_name']) as $user) {
            if (trim((string) $user->last_name) === '' && preg_match($whole, $user->first_name)) {
                DB::table('users')->where('id', $user->id)->update([
                    'first_name' => self::NAME,
                    'slug' => Str::slug(self::NAME),
                    'vocative' => null,
                ]);
            }
        }

        foreach (['comments', 'prayers'] as $table) {
            foreach (DB::table($table)->where('user_name', 'like', '%•••%')->get(['id', 'user_name']) as $row) {
                if (preg_match($whole, trim($row->user_name))) {
                    DB::table($table)->where('id', $row->id)->update(['user_name' => self::NAME]);
                }
            }
        }

        // Kanály pomenované maskou, aj s poradovým číslom menovcov.
        foreach (DB::table('canals')->where('title', 'like', '%•••%')->orderBy('id')->get(['id', 'title']) as $canal) {
            if (preg_match('/^'.self::MASK.'( \(\d+\))?$/u', $canal->title)) {
                $title = Canal::uniqueTitle(self::NAME, $canal->id);
                DB::table('canals')->where('id', $canal->id)->update(['title' => $title, 'slug' => Str::slug($title)]);
            }
        }

        // Odpovede portálu (App\Services\GuestReplier), ktoré človeka oslovili maskou.
        foreach (DB::table('comments')->where('source', 'system')->where('body', 'like', '%•••%')->get(['id', 'body']) as $comment) {
            DB::table('comments')->where('id', $comment->id)->update(['body' => $this->withoutAddress($comment->body)]);
        }

        // Zvonček: „P•••8 odpovedal na váš komentár…“ (v JSON je bodka ako \u2022).
        $notifications = DB::table('notifications')
            ->where(fn ($q) => $q->where('data', 'like', '%•••%')->orWhere('data', 'like', '%u2022%'))
            ->get(['id', 'data']);

        foreach ($notifications as $notification) {
            $data = json_decode($notification->data, true);

            if (is_string($data['message'] ?? null)) {
                $data['message'] = preg_replace('/^'.self::MASK.'(?= )/u', self::NAME, $data['message']);
                DB::table('notifications')->where('id', $notification->id)->update(['data' => json_encode($data)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('pending_comments', function (Blueprint $table) {
            $table->dropColumn('user_name');
        });
    }

    /** „P•••8, rozumieme…“ → „Rozumieme…“; „Ďakujeme, P•••8, za…“ → „Ďakujeme, za…“. */
    private function withoutAddress(string $body): string
    {
        $start = '/^'.self::MASK.'\s*[,!:]\s*/u';

        if (preg_match($start, $body)) {
            $body = Str::ucfirst(preg_replace($start, '', $body));
        }

        // Oslovenie vnútri vety aj s čiarkou pred ním.
        $body = preg_replace('/,\s*'.self::MASK.'(?=\s*[,.!?])/u', '', $body);

        return preg_replace('/'.self::MASK.'/u', self::NAME, $body);
    }
};
