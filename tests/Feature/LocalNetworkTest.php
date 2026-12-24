<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalNetworkTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_network_address_can_sign_in_only_in_development(): void
    {
        foreach (['http://192.168.0.5:8000', 'http://8.8.8.8', 'http://evil.example'] as $host) {
            $this->get($host.'/up')->assertOk();
            $this->assertNotContains(parse_url($host, PHP_URL_HOST).':8000', config('sanctum.stateful'));
        }

        $this->app['env'] = 'local';
        $before = config('sanctum.stateful');
        foreach (['http://8.8.8.8/up', 'http://evil.example/up', 'http://127.0.0.1:9999/up'] as $url) {
            $this->get($url);
            $this->assertSame($before, config('sanctum.stateful'));
        }
        $this->get('http://192.168.0.5:8000/up');
        $this->assertContains('192.168.0.5:8000', config('sanctum.stateful'));
    }

    public function test_login_can_be_remembered(): void
    {
        $user = User::factory()->create();
        $login = fn (array $extra) => $this->withHeader('Origin', 'http://localhost')->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'] + $extra);

        $names = fn ($response) => collect($response->headers->getCookies())->map->getName()->filter(fn ($name) => str_starts_with($name, 'remember_'))->count();
        $this->assertSame(0, $names($login([])->assertOk()));
        $this->assertSame(1, $names($login(['remember' => true])->assertOk()));
    }
}
