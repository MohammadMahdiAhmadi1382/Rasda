<?php
namespace Velox\Rasda;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController
{
    /** super_admin همه‌ی سایت‌ها را می‌بیند؛ بقیه فقط سایت‌هایی که به آن‌ها اعطا شده */
    private function allowedSites(Request $r)
    {
        $user = $r->user();
        abort_unless($user && in_array($user->role, config('rasda.panel_roles'), true), 403);
        $q = DB::table('rasda_sites');
        if ($user->role !== 'super_admin') {
            $q->whereIn('id', DB::table('rasda_site_users')->where('user_id', $user->id)->select('site_id'));
        }
        return $q;
    }

    public function sites(Request $r)
    {
        return $this->allowedSites($r)->get(['id', 'name', 'public_id']);
    }

    private function onlySuper(Request $r): void
    {
        abort_unless($r->user()?->role === 'super_admin', 403);
    }

    public function me(Request $r)
    {
        return ['can_manage' => $r->user()?->role === 'super_admin'];
    }

    public function credentials(Request $r, int $site)
    {
        $this->onlySuper($r);
        $row = DB::table('rasda_sites')->where('id', $site)->first();
        abort_unless($row, 404);
        return response()->json(['secret' => $row->secret,
            'domains' => DB::table('rasda_domains')->where('site_id', $site)->pluck('domain')])
            ->header('Cache-Control', 'no-store');
    }

    public function createSite(Request $r)
    {
        $this->onlySuper($r);
        $d = $r->validate(['name' => 'required|string|max:120', 'domains' => 'required|array|min:1',
            'domains.*' => ['required', 'regex:/^[a-z0-9.-]{3,190}$/']]);
        $id = DB::transaction(function () use ($d) {
            $id = DB::table('rasda_sites')->insertGetId(['tenant_id' => 'velox', 'name' => $d['name'],
                'public_id' => 'rs_'.\Illuminate\Support\Str::random(24), 'secret' => \Illuminate\Support\Str::random(48),
                'created_at' => now(), 'updated_at' => now()]);
            foreach (array_unique($d['domains']) as $domain) {
                DB::table('rasda_domains')->insert(['tenant_id' => 'velox', 'site_id' => $id, 'domain' => $domain]);
            }
            return $id;
        });
        return response()->json(['id' => $id], 201);
    }

    public function report(Request $r, int $site)
    {
        $row = $this->allowedSites($r)->where('id', $site)->first();
        abort_unless($row, 404);
        $tenant = $row->tenant_id;
        $d = $r->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $tz = config('rasda.timezone');
        $a = Carbon::parse($d['from'], $tz)->startOfDay()->utc();
        $b = Carbon::parse($d['to'], $tz)->endOfDay()->utc();
        $len = (int) $a->diffInSeconds($b, true) + 1;
        abort_if($len > 367 * 86400, 422, 'range too long');

        $sessions = fn ($x, $y) => DB::table('rasda_sessions as s')->where('s.tenant_id', $tenant)
            ->where('s.site_id', $site)->whereBetween('s.started_at', [$x, $y]);
        $events = fn ($x, $y) => $sessions($x, $y)->join('rasda_events as e', 'e.session_id', '=', 's.id');
        $totals = function ($x, $y) use ($sessions, $events) {
            $n = $sessions($x, $y)->count();
            $buyers = $events($x, $y)->where('e.name', 'purchase')->distinct()->count('s.id');
            return ['sessions' => $n, 'visitors' => $sessions($x, $y)->distinct()->count('s.visitor_id'),
                'new_visitors' => $sessions($x, $y)->where('s.is_new', true)->count(),
                'page_views' => $events($x, $y)->where('e.name', 'page_view')->count(),
                'add_to_cart' => $events($x, $y)->where('e.name', 'add_to_cart')->count(),
                'purchases' => $events($x, $y)->where('e.name', 'purchase')->count(),
                'revenue' => (int) $events($x, $y)->sum('e.value'),
                'conversion_rate' => $n ? round($buyers * 100 / $n, 2) : null];
        };

        $now = $totals($a, $b);
        $prev = $totals($a->copy()->subSeconds($len), $b->copy()->subSeconds($len));
        $sources = $sessions($a, $b)
            ->leftJoin('rasda_events as e', fn ($j) => $j->on('e.session_id', '=', 's.id')->where('e.name', 'purchase'))
            ->groupBy('s.source')
            ->selectRaw('s.source, count(distinct s.id) sessions, count(e.id) purchases, coalesce(sum(e.value),0) revenue')
            ->orderByDesc('sessions')->get();
        $pages = $events($a, $b)->where('e.name', 'page_view')->groupBy('e.path')
            ->selectRaw('e.path, count(*) views')->orderByDesc('views')->limit(10)->get();
        $landing = $sessions($a, $b)->groupBy('s.landing_path')
            ->selectRaw('s.landing_path path, count(*) views')->orderByDesc('views')->limit(10)->get();
        $campaigns = $sessions($a, $b)->whereNotNull('s.utm_campaign')->groupBy('s.utm_campaign')
            ->selectRaw('s.utm_campaign campaign, count(*) sessions')->orderByDesc('sessions')->get();

        // تحلیل قاعده‌محور (هوش مصنوعی نیست)
        $insights = [];
        if ($now['sessions'] < 100 || $prev['sessions'] < 100) {
            $insights[] = 'داده برای مقایسه‌ی قابل اتکا کافی نیست (حداقل ۱۰۰ نشست در هر بازه).';
        } else {
            $change = round(($now['sessions'] - $prev['sessions']) * 100 / $prev['sessions']);
            if (abs($change) >= 20) $insights[] = "تعداد نشست‌ها نسبت به بازه‌ی قبل {$change}٪ تغییر کرده است.";
            if ($prev['conversion_rate'] > 0 && $now['conversion_rate'] < $prev['conversion_rate'] * 0.8)
                $insights[] = 'نرخ تبدیل بیش از ۲۰٪ افت کرده؛ صفحات محصول و پرداخت را بررسی کنید.';
        }

        $series = [];
        for ($c = $a->copy()->setTimezone($tz); $c->lte($b); $c->addDay()) {
            $series[$c->format('Y-m-d')] = ['date' => $c->format('Y-m-d'), 'sessions' => 0, 'page_views' => 0];
        }
        $add = function ($time, $key) use (&$series, $tz) {
            $day = Carbon::parse($time, 'UTC')->setTimezone($tz)->format('Y-m-d');
            if (isset($series[$day])) $series[$day][$key]++;
        };
        foreach ($sessions($a, $b)->select('s.started_at')->cursor() as $x) $add($x->started_at, 'sessions');
        foreach ($events($a, $b)->where('e.name', 'page_view')->select('e.occurred_at')->cursor() as $x) $add($x->occurred_at, 'page_views');

        return ['series' => array_values($series), 'totals' => $now, 'previous' => $prev, 'sources' => $sources, 'pages' => $pages,
            'landing' => $landing, 'campaigns' => $campaigns, 'insights' => $insights];
    }
}
