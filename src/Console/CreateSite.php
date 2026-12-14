<?php
namespace Velox\Rasda\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateSite extends Command
{
    protected $signature = 'rasda:site {name} {domains* : فقط نام دامنه، بدون http و پورت}';
    protected $description = 'ساخت فروشگاه جدید در رَصدا';

    public function handle(): int
    {
        $domains = array_unique(array_map('strtolower', $this->argument('domains')));
        foreach ($domains as $d) {
            if (!preg_match('/^[a-z0-9.-]{3,190}$/', $d)) {
                $this->error("دامنه نامعتبر: $d");
                return self::FAILURE;
            }
        }
        $public = 'rs_'.Str::random(24);
        $secret = Str::random(48);
        $id = DB::transaction(function () use ($domains, $public, $secret) {
            $id = DB::table('rasda_sites')->insertGetId(['tenant_id' => 'velox', 'name' => $this->argument('name'),
                'public_id' => $public, 'secret' => $secret, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($domains as $d) {
                DB::table('rasda_domains')->insert(['tenant_id' => 'velox', 'site_id' => $id, 'domain' => $d]);
            }
            return $id;
        });
        $this->info("id=$id\nsite-id=$public\nsecret=$secret");
        return self::SUCCESS;
    }
}
