<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guards against a regression that reached a user: behind a TLS-terminating
 * proxy that does not send X-Forwarded-Proto, Laravel guessed `http` and
 * emitted absolute http:// URLs. On an https page the browser blocked the
 * stylesheet as mixed content and the app rendered unstyled, with login
 * impossible.
 *
 * Everything the browser consumes must therefore be root-relative, so the
 * scheme and host come from the address the user actually typed.
 */
class ProxyUrlTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'administrator', 'is_active' => true]);
    }

    private function seedProject(): void
    {
        $type = ProjectType::create(['name' => 'Client Portal', 'slug' => 'client-portal', 'color' => 'violet']);
        $client = Client::create(['name' => 'Northwind Trading', 'code' => 'AH-NWT']);

        Project::create([
            'client_id' => $client->id,
            'project_type_id' => $type->id,
            'name' => 'Meridian Client Portal',
            'code' => 'AH-NWT-001',
            'environment' => 'production',
            'status' => 'active',
        ]);
    }

    /** Simulate a proxy that forwards the Host but no scheme hint. */
    private function proxied(): array
    {
        return ['HTTP_HOST' => '8000-sandbox.example.app'];
    }

    public function test_the_login_page_emits_no_absolute_urls(): void
    {
        $html = $this->withServerVariables($this->proxied())->get('/login')->getContent();

        $this->assertStringContainsString('href="/css/app.css"', $html);
        $this->assertStringNotContainsString('http://8000-sandbox.example.app', $html);
    }

    public function test_authenticated_pages_emit_no_absolute_urls(): void
    {
        $this->seedProject();
        $admin = $this->admin();

        $pages = ['/', '/projects', '/diagrams', '/diagrams?view=list',
            '/administration', '/administration/backups', '/administration/recycle-bin'];

        foreach ($pages as $page) {
            $html = $this->actingAs($admin)
                ->withServerVariables($this->proxied())
                ->get($page)
                ->assertOk()
                ->getContent();

            $this->assertStringNotContainsString(
                'http://8000-sandbox.example.app',
                $html,
                "{$page} emitted an absolute URL; it would break behind a TLS proxy."
            );
        }
    }

    public function test_the_stylesheet_and_script_are_referenced_relatively(): void
    {
        $this->seedProject();

        $html = $this->actingAs($this->admin())
            ->withServerVariables($this->proxied())
            ->get('/')
            ->getContent();

        $this->assertStringContainsString('href="/css/app.css"', $html);
        $this->assertStringContainsString('src="/js/app.js"', $html);
    }

    public function test_form_actions_are_relative(): void
    {
        $html = $this->withServerVariables($this->proxied())->get('/login')->getContent();

        $this->assertStringContainsString('action="/login"', $html);
    }

    public function test_the_guest_redirect_is_relative(): void
    {
        $response = $this->withServerVariables($this->proxied())->get('/');

        $this->assertSame('/login', $response->headers->get('Location'));
    }

    public function test_the_login_redirect_is_relative(): void
    {
        $user = User::factory()->create(['role' => 'administrator', 'is_active' => true]);

        $response = $this->withServerVariables($this->proxied())->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertSame('/', $response->headers->get('Location'));
    }

    public function test_the_logout_redirect_is_relative(): void
    {
        $response = $this->actingAs($this->admin())
            ->withServerVariables($this->proxied())
            ->post('/logout');

        $this->assertSame('/login', $response->headers->get('Location'));
    }

    public function test_redirects_to_other_hosts_are_left_alone(): void
    {
        // The middleware must only rewrite redirects pointing back at us.
        $request = \Illuminate\Http\Request::create('https://8000-sandbox.example.app/x');
        $external = new \Illuminate\Http\RedirectResponse('https://docs.example.com/guide?a=1');

        $result = \App\Http\Middleware\RelativeRedirects::relativise($external, $request);

        $this->assertSame('https://docs.example.com/guide?a=1', $result->getTargetUrl());
    }

    /**
     * Browsers silently reject `SameSite=None` without `Secure`, which drops
     * the session cookie and turns every POST into a 419. If one is set the
     * other must be too.
     */
    public function test_samesite_none_is_always_paired_with_secure(): void
    {
        // Reads the real configuration rather than a combination invented here.
        $sameSite = config('session.same_site');
        $secure = config('session.secure');

        if ($sameSite !== 'none') {
            $this->assertTrue(true, 'Default SameSite is in use; no pairing requirement.');

            return;
        }

        $this->assertTrue(
            $secure === true,
            'SESSION_SAME_SITE=none requires SESSION_SECURE_COOKIE=true — browsers discard the '
            .'cookie otherwise, and every POST fails with 419.'
        );
    }

    public function test_nothing_blocks_iframe_embedding(): void
    {
        $response = $this->withServerVariables($this->proxied())->get('/login');

        $this->assertNull($response->headers->get('X-Frame-Options'));
        $this->assertStringNotContainsString(
            'frame-ancestors',
            (string) $response->headers->get('Content-Security-Policy'),
        );
    }

    public function test_query_strings_survive_relativising(): void
    {
        $request = \Illuminate\Http\Request::create('http://8000-sandbox.example.app/x');
        $internal = new \Illuminate\Http\RedirectResponse('http://8000-sandbox.example.app/diagrams?view=list&page=2');

        $result = \App\Http\Middleware\RelativeRedirects::relativise($internal, $request);

        $this->assertSame('/diagrams?view=list&page=2', $result->getTargetUrl());
    }
}
