<?php
namespace Velox\Rasda;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminController
{
    private function tenant(Request $r): string
    {
        $id = data_get($r->user(), config('rasda.tenant_attribute'));
        abort_if($id === null, 403);
        return (string) $id;
    }

    public function sites(Request $r)
    {
        return DB::table('rasda_sites')->where('tenant_id', $this->tenant($r))->get(['id', 'name', 'public_id']);
    }

    public function createSite(Request $r)
    {
        $tenant = $this->tenant($r);
        $d = $r->validate(['name' => 'required|string|max:120', 'domains' => 'required|array|min:1',
            'domains.*' => ['required', 'regex:/^[a-z0-9.-]{3,190}$/']]);
        return DB::transaction(function () use ($tenant, $d) {
            $public = 'rs_'.Str::random(24);
            $secret = Str::random(48);
            $id = DB::table('rasda_sites')->insertGetId(['tenant_id' => $tenant, 'name' => $d['name'],
                'public_id' => $public, 'secret' => $secret, 'created_at' => now(), 'updated_at' => now()]);
            foreach (array_unique($d['domains']) as $domain) {
                DB::table('rasda_domains')->insert(['tenant_id' => $tenant, 'site_id' => $id, 'domain' => $domain]);
            }
            return response()->json(compact('id', 'secret') + ['public_id' => $public], 201);
        });
    }

    public function report(Request $r, int $site)
    {
        $tenant = $this->tenant($r);
        abort_unless(DB::table('rasda_sites')->where(['id' => $site, 'tenant_id' => $tenant])->exists(), 404);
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

        return ['totals' => $now, 'previous' => $prev, 'sources' => $sources, 'pages' => $pages,
            'landing' => $landing, 'campaigns' => $campaigns, 'insights' => $insights];
    }
}
