<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function analyticsPayload(string $url = 'https://tobias-hopp.de/article?token=private#section'): array
{
    return [
        'event' => 'pageview',
        'url' => $url,
        'referrer' => 'https://example.org/private?email=test@example.org',
    ];
}

it('stores a minimized pageview and groups a visitor only within a site and day', function () {
    $this->travelTo(now()->utc()->setDate(2026, 12, 28)->startOfDay());

    $this->withHeaders(['Origin' => 'https://tobias-hopp.de', 'User-Agent' => 'Example browser'])
        ->postJson('/api/v1/track', analyticsPayload())
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://tobias-hopp.de');
    $this->withHeaders(['Origin' => 'https://tobias-hopp.de', 'User-Agent' => 'Example browser'])
        ->postJson('/api/v1/track', analyticsPayload())->assertNoContent();
    $this->withHeaders(['Origin' => 'https://rezeptbuch.tobias-hopp.de', 'User-Agent' => 'Example browser'])
        ->postJson('/api/v1/track', analyticsPayload('https://rezeptbuch.tobias-hopp.de/'))->assertNoContent();
    $this->travel(1)->days();
    $this->withHeaders(['Origin' => 'https://tobias-hopp.de', 'User-Agent' => 'Example browser'])
        ->postJson('/api/v1/track', analyticsPayload())->assertNoContent();

    $rows = DB::table('analytics_pageviews')->orderBy('id')->get();
    expect($rows)->toHaveCount(4)
        ->and($rows[0]->site)->toBe('tobias-hopp.de')
        ->and($rows[0]->path)->toBe('/article')
        ->and($rows[0]->referrer)->toBe('example.org')
        ->and($rows[0]->visitor_hash)->toBe($rows[1]->visitor_hash)
        ->and($rows[0]->visitor_hash)->not->toBe($rows[2]->visitor_hash)
        ->and($rows[0]->visitor_hash)->not->toBe($rows[3]->visitor_hash)
        ->and((array) $rows[0])->not->toHaveKeys(['ip', 'user_agent', 'url']);
});

it('rejects invalid events, unconfigured sites, and mismatched origins', function () {
    $this->postJson('/api/v1/track', [...analyticsPayload(), 'event' => 'click'])->assertUnprocessable();
    $this->postJson('/api/v1/track', analyticsPayload('https://other.example/'))->assertUnprocessable();
    $this->withHeader('Origin', 'https://other.example')
        ->postJson('/api/v1/track', analyticsPayload())->assertForbidden();
    expect(DB::table('analytics_pageviews')->count())->toBe(0);
});

it('stores validated attribution and rejects invalid campaign values', function () {
    $this->postJson('/api/v1/track', [
        ...analyticsPayload(),
        'attribution' => ['source' => 'application', 'medium' => 'job_application', 'campaign' => 'haeger'],
    ])->assertNoContent();

    $this->assertDatabaseHas('analytics_pageviews', [
        'attribution_source' => 'application',
        'attribution_medium' => 'job_application',
        'attribution_campaign' => 'haeger',
    ]);

    $this->postJson('/api/v1/track', [
        ...analyticsPayload(),
        'attribution' => ['source' => 'application', 'campaign' => 'person@example.org'],
    ])->assertUnprocessable()->assertJsonValidationErrors('attribution.campaign');
    $this->postJson('/api/v1/track', [
        ...analyticsPayload(),
        'attribution' => ['campaign' => 'haeger'],
    ])->assertUnprocessable()->assertJsonValidationErrors('attribution.source');
    $this->postJson('/api/v1/track', [
        ...analyticsPayload(),
        'attribution' => ['source' => str_repeat('a', 65)],
    ])->assertUnprocessable()->assertJsonValidationErrors('attribution.source');
    expect(DB::table('analytics_pageviews')->count())->toBe(1);
});

it('reports campaign combinations and filters pageviews by exact attribution', function () {
    $this->travelTo(now()->utc()->setDate(2026, 12, 29)->startOfDay());
    $this->postJson('/api/v1/track', [
        ...analyticsPayload(),
        'attribution' => ['source' => 'application', 'medium' => null, 'campaign' => 'haeger'],
    ])->assertNoContent();
    $this->postJson('/api/v1/track', [
        ...analyticsPayload('https://tobias-hopp.de/portfolio'),
        'attribution' => ['source' => 'application', 'medium' => null, 'campaign' => 'haeger'],
    ])->assertNoContent();
    $this->postJson('/api/v1/track', [
        ...analyticsPayload('https://tobias-hopp.de/other'),
        'attribution' => ['source' => 'application', 'medium' => 'job_application', 'campaign' => 'haeger'],
    ])->assertNoContent();
    $this->postJson('/api/v1/track', analyticsPayload('https://tobias-hopp.de/direct'))->assertNoContent();

    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/analytics?site=tobias-hopp.de&days=7&source=application&medium=&campaign=haeger')
        ->assertOk()
        ->assertJsonPath('pageviews', 2)
        ->assertJsonPath('campaigns.0.attribution_source', 'application')
        ->assertJsonPath('campaigns.0.attribution_medium', null)
        ->assertJsonPath('campaigns.0.attribution_campaign', 'haeger')
        ->assertJsonPath('campaigns.0.pageviews', 2)
        ->assertJsonCount(2, 'campaigns')
        ->assertJsonCount(2, 'pages')
        ->assertJsonMissing(['path' => '/other']);
});

it('groups www pageviews under the main site without weakening origin checks', function () {
    $this->withHeader('Origin', 'https://www.tobias-hopp.de')
        ->postJson('/api/v1/track', analyticsPayload('https://www.tobias-hopp.de/de/'))
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://www.tobias-hopp.de');

    expect(DB::table('analytics_pageviews')->value('site'))->toBe('tobias-hopp.de');

    $this->withHeader('Origin', 'https://tobias-hopp.de')
        ->postJson('/api/v1/track', analyticsPayload('https://www.tobias-hopp.de/de/'))
        ->assertForbidden();

    config(['analytics.sites' => ['rezeptbuch.tobias-hopp.de']]);
    $this->withHeader('Origin', 'https://www.tobias-hopp.de')
        ->postJson('/api/v1/track', analyticsPayload('https://www.tobias-hopp.de/de/'))
        ->assertUnprocessable();
    expect(DB::table('analytics_pageviews')->count())->toBe(1);
});

it('allows configured websites through browser CORS preflight', function () {
    $this->call('OPTIONS', '/api/v1/track', server: [
        'HTTP_ORIGIN' => 'https://rezeptbuch.tobias-hopp.de',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
    ])->assertHeader('Access-Control-Allow-Origin', 'https://rezeptbuch.tobias-hopp.de');
});

it('restricts reports to verified admins and returns daily estimates and page totals', function () {
    $this->getJson('/api/v1/analytics')->assertUnauthorized();
    Role::create(['name' => 'user', 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole('user');
    $this->actingAs($user, 'sanctum')->getJson('/api/v1/analytics')->assertForbidden();

    $this->travelTo(now()->utc()->setDate(2026, 12, 28)->startOfDay());
    $this->postJson('/api/v1/track', analyticsPayload())->assertNoContent();
    $this->postJson('/api/v1/track', analyticsPayload())->assertNoContent();
    $this->travel(1)->days();
    $this->postJson('/api/v1/track', analyticsPayload())->assertNoContent();
    $this->postJson('/api/v1/track', analyticsPayload('https://rezeptbuch.tobias-hopp.de/'))->assertNoContent();

    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/analytics?site=tobias-hopp.de&days=7')
        ->assertOk()
        ->assertJsonPath('pageviews', 3)
        ->assertJsonPath('visitor_days', 2)
        ->assertJsonPath('daily.0.pageviews', 2)
        ->assertJsonPath('daily.0.visitors', 1)
        ->assertJsonPath('pages.0.path', '/article')
        ->assertJsonPath('referrers.0.referrer', 'example.org');
    $this->getJson('/api/v1/analytics?site=other.example&days=7')->assertUnprocessable();
    $this->getJson('/api/v1/analytics?site=tobias-hopp.de&days=999')->assertUnprocessable();
});

it('prunes only pageviews older than twelve months', function () {
    $this->travelTo(now()->utc()->setDate(2026, 12, 30)->startOfDay());
    $this->postJson('/api/v1/track', analyticsPayload())->assertNoContent();
    DB::table('analytics_pageviews')->update(['created_at' => now()->subYear()->subSecond()]);
    $this->postJson('/api/v1/track', analyticsPayload())->assertNoContent();

    $this->artisan('analytics:prune')->assertSuccessful();
    expect(DB::table('analytics_pageviews')->count())->toBe(1);
});
