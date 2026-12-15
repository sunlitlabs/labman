<?php

use App\Models\Setting;
use App\Models\Zone;
use App\Support\Vault;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credentials', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
            $t->text('username')->nullable();   // encrypted
            $t->text('secret');                 // encrypted: a password or token
            $t->json('hosts')->nullable();      // where it has been used
            $t->timestamps();
        });

        // Move the logins and tokens saved so far into the vault.
        foreach (Setting::query()->where('key', 'like', 'npm.%email')->pluck('key') as $key) {
            $prefix = substr($key, 0, -strlen('email'));
            $zone = preg_match('/^npm\.z(\d+)\./', $key, $m) ? Zone::find((int) $m[1])?->name : null;
            $this->move($prefix.'credential', 'Nginx Proxy Manager'.($zone ? " ({$zone})" : ''), $key, $prefix.'password', $prefix.'url');
        }
        $this->move('adguard.credential', 'AdGuard Home', 'adguard.username', 'adguard.password', 'adguard.url');
        $this->move('coolify.token_credential', 'Coolify API token', null, 'coolify.token', 'coolify.url');
        $this->move('coolify.github_credential', 'GitHub token', null, 'coolify.github_token', null);
        $this->move('scripts.credential', 'Scripts repository token', null, 'scripts.token', 'scripts.url');
    }

    public function down(): void
    {
        Schema::dropIfExists('credentials');
    }

    private function move(string $slot, string $name, ?string $userKey, string $secretKey, ?string $urlKey): void
    {
        $read = function (string $key): ?string {
            $raw = Setting::query()->whereKey($key)->value('value');
            try {
                return $raw === null ? null : Crypt::decryptString($raw);
            } catch (DecryptException) {
                return null; // unreadable since the application key changed: left where it is
            }
        };
        $secret = $read($secretKey);
        $username = $userKey ? $read($userKey) : null;

        if ($secret === null) {
            return;
        }
        if ($secret !== '' || filled($username)) {
            $credential = Vault::keep(null, $name, $username, $secret);
            Vault::used($credential, $urlKey ? (string) Setting::query()->whereKey($urlKey)->value('value') : '');
            Setting::query()->updateOrCreate(['key' => $slot], ['value' => (string) $credential->id]);
        }
        Setting::query()->whereIn('key', array_filter([$secretKey, $userKey]))->delete();
    }
};
