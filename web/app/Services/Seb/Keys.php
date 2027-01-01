<?php

namespace App\Services\Seb;

use App\Models\SebProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class Keys
{
    public function requestUrl(Request $r): string
    {
        $origin = rtrim(config('app.url'), '/');
        abort_unless(hash_equals($origin, $r->getSchemeAndHttpHost()) && str_starts_with($r->getRequestUri(), '/'), 403);

        return $origin.$r->getRequestUri();
    }

    public function digest(string $url, string $key): string
    {
        return hash('sha256', explode('#', $url, 2)[0].strtolower($key));
    }

    public function valid(SebProfile $profile, string $url, string $bek, string $ck, ?string $version = null): bool
    {
        if (! $profile->active || ! preg_match('/^[0-9a-f]{64}$/iD', $bek) || ! preg_match('/^[0-9a-f]{64}$/iD', $ck)) {
            return false;
        }
        if ($version !== null) {
            $parts = explode('_', $version, 5);
            if (count($parts) !== 5 || ! hash_equals($profile->platform, $parts[1]) || ! hash_equals($profile->version, $parts[2])) {
                return false;
            }
        }
        $app = hash_equals($this->digest($url, $profile->bek), strtolower($bek));
        $config = hash_equals($this->digest($url, $profile->ck), strtolower($ck));

        return $app && $config;
    }

    public function matches(Request $r, SebProfile $profile, string $kind, string $pageUrl): bool
    {
        if ($kind === 'seb_headers') {
            return $this->valid($profile, $this->requestUrl($r), (string) $r->header('X-SafeExamBrowser-RequestHash'),
                (string) $r->header('X-SafeExamBrowser-ConfigKeyHash'));
        }
        if ($kind !== 'seb_js') {
            return false;
        }
        if ($r->hasHeader('X-SafeExamBrowser-RequestHash') || $r->hasHeader('X-SafeExamBrowser-ConfigKeyHash')) {
            if (! $this->matches($r, $profile, 'seb_headers', $pageUrl)) {
                return false;
            }
        }

        return $this->valid($profile, $pageUrl, (string) $r->header('X-CBT-SEB-BEK'), (string) $r->header('X-CBT-SEB-CK'),
            (string) $r->header('X-CBT-SEB-Version'));
    }

    public function page(object $session): string
    {
        $claims = json_decode($session->capabilities, true, 8, JSON_THROW_ON_ERROR);
        abort_unless(isset($claims['page']) && Str::isUuid($claims['page']), 403);
        if (! $session->exam_attempt_id) {
            return route('student.exam', [$session->exam_id, 'seb' => $claims['page']]);
        }

        return route('attempt.shell',[$session->exam_attempt_id, 'v' => $claims['page']]);
    }
}
