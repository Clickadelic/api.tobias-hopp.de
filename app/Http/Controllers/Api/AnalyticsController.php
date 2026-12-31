<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Analytics", description: "Page-view tracking and analytics reporting")]
class AnalyticsController extends Controller
{
    #[OA\Post(
        path: "/api/v1/track",
        summary: "Track a page view",
        tags: ["Analytics"],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["event", "url"], properties: [
            new OA\Property(property: "event", type: "string", enum: ["pageview"]),
            new OA\Property(property: "url", type: "string", format: "uri"),
            new OA\Property(property: "referrer", type: "string", format: "uri", nullable: true),
            new OA\Property(property: "attribution", type: "object", properties: [
                new OA\Property(property: "source", type: "string"),
                new OA\Property(property: "medium", type: "string", nullable: true),
                new OA\Property(property: "campaign", type: "string", nullable: true),
            ]),
        ])),
        responses: [
            new OA\Response(response: 204, description: "Page view recorded"),
            new OA\Response(response: 403, description: "Origin does not match the tracked website"),
            new OA\Response(response: 422, description: "Invalid or unconfigured website", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError")),
            new OA\Response(response: 503, description: "Analytics is not configured"),
        ]
    )]
    public function store(Request $request): Response
    {
        $data = $request->validate([
            'event' => ['required', Rule::in(['pageview'])],
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'referrer' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'attribution' => ['sometimes', 'array:source,medium,campaign'],
            'attribution.source' => ['required_with:attribution', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
            'attribution.medium' => ['nullable', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
            'attribution.campaign' => ['nullable', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
        ]);

        $site = strtolower((string) parse_url($data['url'], PHP_URL_HOST));
        $origin = $request->headers->get('Origin');
        $originHost = $origin ? strtolower((string) parse_url($origin, PHP_URL_HOST)) : null;
        $canonicalSite = $site === 'www.tobias-hopp.de' && in_array('tobias-hopp.de', config('analytics.sites'), true)
            ? 'tobias-hopp.de'
            : $site;

        abort_unless(in_array($canonicalSite, config('analytics.sites'), true), 422, 'Website is not configured for analytics.');
        abort_if($origin !== null && $originHost !== $site, 403, 'Origin does not match the tracked website.');
        $site = $canonicalSite;

        $ip = $request->ip();
        $key = config('app.key');
        abort_if(! $ip || ! is_string($key) || $key === '', 503, 'Analytics is not configured.');

        $now = now()->utc();
        $visitor = json_encode([$site, $now->toDateString(), $ip, $request->userAgent() ?? ''], JSON_THROW_ON_ERROR);
        $referrer = isset($data['referrer']) ? parse_url($data['referrer'], PHP_URL_HOST) : null;

        DB::table('analytics_pageviews')->insert([
            'site' => $site,
            'path' => parse_url($data['url'], PHP_URL_PATH) ?: '/',
            'referrer' => $referrer ? strtolower($referrer) : null,
            'attribution_source' => $data['attribution']['source'] ?? null,
            'attribution_medium' => $data['attribution']['medium'] ?? null,
            'attribution_campaign' => $data['attribution']['campaign'] ?? null,
            'visitor_hash' => hash_hmac('sha256', $visitor, $key),
            'visit_date' => $now->toDateString(),
            'created_at' => $now,
        ]);

        return response()->noContent();
    }

    #[OA\Get(
        path: "/api/v1/analytics",
        summary: "Get analytics report",
        security: [["sanctum" => []]],
        tags: ["Analytics"],
        parameters: [
            new OA\Parameter(name: "site", in: "query", schema: new OA\Schema(type: "string")),
            new OA\Parameter(name: "days", in: "query", schema: new OA\Schema(type: "integer", enum: [7, 30, 90])),
            new OA\Parameter(name: "source", in: "query", schema: new OA\Schema(type: "string")),
            new OA\Parameter(name: "medium", in: "query", schema: new OA\Schema(type: "string")),
            new OA\Parameter(name: "campaign", in: "query", schema: new OA\Schema(type: "string")),
        ],
        responses: [
            new OA\Response(response: 200, description: "Analytics report"),
            new OA\Response(response: 401, description: "Unauthenticated", content: new OA\JsonContent(ref: "#/components/schemas/Message")),
            new OA\Response(response: 403, description: "Not an admin or email not verified"),
            new OA\Response(response: 503, description: "No analytics websites are configured"),
        ]
    )]
    public function index(Request $request)
    {
        $data = $request->validate([
            'site' => ['sometimes', 'required', Rule::in(config('analytics.sites'))],
            'days' => ['sometimes', 'integer', Rule::in([7, 30, 90])],
            'source' => ['sometimes', 'required', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
            'medium' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
            'campaign' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
        ]);

        $days = (int) ($data['days'] ?? 30);
        $site = $data['site'] ?? (config('analytics.sites')[0] ?? null);
        abort_if($site === null, 503, 'No analytics websites are configured.');
        $start = now()->utc()->startOfDay()->subDays($days - 1);
        $pageviews = DB::table('analytics_pageviews')
            ->where('site', $site)
            ->where('visit_date', '>=', $start->toDateString())
            ->where('visit_date', '<=', now()->utc()->toDateString());

        $campaigns = (clone $pageviews)
            ->whereNotNull('attribution_source')
            ->select('attribution_source', 'attribution_medium', 'attribution_campaign')
            ->selectRaw('COUNT(*) as pageviews')
            ->groupBy('attribution_source', 'attribution_medium', 'attribution_campaign')
            ->orderByDesc('pageviews')
            ->limit(100)
            ->get();

        foreach (['source', 'medium', 'campaign'] as $field) {
            if (array_key_exists($field, $data)) {
                $pageviews->where('attribution_'.$field, $data[$field]);
            }
        }

        $daily = (clone $pageviews)
            ->select('visit_date')
            ->selectRaw('COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors')
            ->groupBy('visit_date')
            ->orderBy('visit_date')
            ->get();

        $pages = (clone $pageviews)
            ->select('path')
            ->selectRaw('COUNT(*) as pageviews')
            ->groupBy('path')
            ->orderByDesc('pageviews')
            ->limit(10)
            ->get();

        $referrers = (clone $pageviews)
            ->whereNotNull('referrer')
            ->select('referrer')
            ->selectRaw('COUNT(*) as pageviews')
            ->groupBy('referrer')
            ->orderByDesc('pageviews')
            ->limit(10)
            ->get();

        return response()->json([
            'sites' => config('analytics.sites'),
            'site' => $site,
            'days' => $days,
            'pageviews' => (int) $daily->sum('pageviews'),
            'visitor_days' => (int) $daily->sum('visitors'),
            'daily' => $daily,
            'pages' => $pages,
            'referrers' => $referrers,
            'campaigns' => $campaigns,
        ]);
    }
}
