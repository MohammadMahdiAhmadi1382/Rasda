<?php
namespace Velox\Rasda;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CollectController
{
    public function browser(Request $r)
    {
        if (preg_match('/bot|crawl|spider|headless|lighthouse/i', (string) $r->userAgent())) return response()->noContent();
        $d = Validator::make(json_decode($r->getContent(), true) ?: [], [
            'site_id' => 'required|string|max:40', 'visitor_id' => 'required|alpha_num|max:40',
            'session_id' => 'required|alpha_num|max:40', 'event_id' => 'required|alpha_num|max:64',
            'name' => ['required', 'regex:/^[a-z0-9_]{1,60}$/', 'not_in:purchase'],
            'path' => 'required|string|max:500', 'referrer' => 'nullable|string|max:190',
            'utm' => 'array', 'utm.*' => 'nullable|string|max:100', 'ad_click' => 'boolean',
        ])->validate();

        $site = DB::table('rasda_sites')->where('public_id', $d['site_id'])->first();
        abort_unless($site, 404);
        $own = DB::table('rasda_domains')->where('site_id', $site->id)->pluck('domain')->all();
        abort_unless(in_array(parse_url((string) $r->header('Origin'), PHP_URL_HOST), $own, true), 403);

        $key = ['site_id' => $site->id, 'session_key' => $d['session_id']];
        $session = DB::table('rasda_sessions')->where($key)->first();
        if (!$session) {
            $utm = $d['utm'] ?? [];
            DB::table('rasda_sessions')->insertOrIgnore($key + [
                'tenant_id' => $site->tenant_id, 'visitor_id' => $d['visitor_id'],
                'is_new' => !DB::table('rasda_sessions')->where('site_id', $site->id)->where('visitor_id', $d['visitor_id'])->exists(),
                'source' => SourceDetector::detect($d['referrer'] ?? null, $utm, $d['ad_click'] ?? false, $own),
                'referrer_host' => $d['referrer'] ?? null, 'utm_source' => $utm['source'] ?? null,
                'utm_medium' => $utm['medium'] ?? null, 'utm_campaign' => $utm['campaign'] ?? null,
                'landing_path' => $d['path'], 'started_at' => now('UTC'),
            ]);
            $session = DB::table('rasda_sessions')->where($key)->first();
        }
        $this->store($site, $session->id, $d['event_id'], $d['name'], $d['path']);
        return response()->noContent();
    }

    /** خرید: فقط از سرور فروشگاه با امضای HMAC */
    public function purchase(Request $r)
    {
        $d = $r->validate(['site_id' => 'required|string', 'session_id' => 'required|string',
            'event_id' => 'required|string|max:64', 'value' => 'required|integer|min:0']);
        $site = DB::table('rasda_sites')->where('public_id', $d['site_id'])->first();
        abort_unless($site && hash_equals(hash_hmac('sha256', $r->getContent(), $site->secret), (string) $r->header('X-Rasda-Signature')), 401);
        $session = DB::table('rasda_sessions')->where('site_id', $site->id)->where('session_key', $d['session_id'])->first();
        abort_unless($session, 422, 'unknown session');
        $this->store($site, $session->id, $d['event_id'], 'purchase', null, $d['value']);
        return response()->noContent();
    }

    private function store($site, $sessionId, $eventId, $name, $path, $value = null): void
    {
        DB::table('rasda_events')->insertOrIgnore([
            'tenant_id' => $site->tenant_id, 'site_id' => $site->id, 'session_id' => $sessionId,
            'event_id' => $eventId, 'name' => $name, 'path' => $path, 'value' => $value, 'occurred_at' => now('UTC'),
        ]);
    }
}
