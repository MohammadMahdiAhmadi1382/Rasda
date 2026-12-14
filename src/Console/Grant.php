<?php
namespace Velox\Rasda\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Grant extends Command
{
    protected $signature = 'rasda:grant {email} {site : شناسه عددی سایت} {--revoke}';
    protected $description = 'اعطا یا لغو دسترسی گزارش یک سایت';

    public function handle(): int
    {
        $user = DB::table('users')->where('email', $this->argument('email'))->first();
        $site = DB::table('rasda_sites')->where('id', $this->argument('site'))->first();
        if (!$user || !$site) {
            $this->error('کاربر یا سایت پیدا نشد.');
            return self::FAILURE;
        }
        $key = ['site_id' => $site->id, 'user_id' => $user->id];
        if ($this->option('revoke')) {
            DB::table('rasda_site_users')->where($key)->delete();
            $this->info('دسترسی لغو شد.');
            return self::SUCCESS;
        }
        if (!in_array($user->role, config('rasda.panel_roles'), true)) {
            $this->error('این کاربر نقش ورود به پنل ندارد.');
            return self::FAILURE;
        }
        DB::table('rasda_site_users')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);
        $this->info('دسترسی داده شد.');
        return self::SUCCESS;
    }
}
