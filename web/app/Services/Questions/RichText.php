<?php

namespace App\Services\Questions;

use App\Models\Question;
use App\Models\User;
use DOMDocument;
use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RichText
{
    private HTMLPurifier $sanitizer;

    public function __construct()
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Allowed', 'p,br,b,strong,i,em,u,sup,sub,ol,ul,li,table,thead,tbody,tr,td[colspan|rowspan],th[colspan|rowspan],img[src|alt],blockquote,code');
        $config->set('URI.DisableExternalResources', true);
        $config->set('Attr.EnableID', false);
        $config->set('HTML.Trusted', false);
        $config->set('Cache.DefinitionImpl', null);
        $this->sanitizer = new HTMLPurifier($config);
    }

    public function clean(string $raw, array &$ids, bool $required = true): string
    {
        $html = trim($this->sanitizer->purify($raw));
        if (str_contains($html, '<img')) {
            $doc = new DOMDocument;
            $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach ($doc->getElementsByTagName('img') as $image) {
                if (! preg_match('~^/media/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$~D', $image->getAttribute('src'), $matches)) {
                    throw ValidationException::withMessages(['media' => 'Gunakan gambar yang diunggah melalui editor.']);
                }
                if (! trim($image->getAttribute('alt'))) {
                    throw ValidationException::withMessages(['media' => 'Isi deskripsi alternatif setiap gambar.']);
                }
                $ids[$matches[1]] = $matches[1];
            }
        }
        if ($required && ! str_contains($html, '<img') && ! preg_match('/[^\s\p{Z}\p{C}]/u', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
            throw ValidationException::withMessages(['body' => 'Teks atau gambar soal dan pilihan tidak boleh kosong.']);
        }
        if (strlen($html) > 60000) {
            throw ValidationException::withMessages(['body' => 'Konten terlalu panjang.']);
        }

        return $html;
    }

    public static function readable(User $user)
    {
        return DB::table('media_files as f')->where(function ($q) use ($user) {
            $q->where('f.user_id', $user->id)->orWhereIn('f.id',
                DB::table('question_media as qm')->join('question_versions as v', 'qm.question_version_id', '=', 'v.id')
                    ->whereIn('v.question_id', Question::availableTo($user)->select('questions.id'))->select('qm.media_file_id'));
        });
    }

    public static function checkMedia(User $user, array $ids): void
    {
        if ($ids && self::readable($user)->whereIn('f.id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['media' => 'Satu atau beberapa gambar tidak dapat digunakan oleh akun ini.']);
        }
    }
}
