<?php

namespace Tests\Unit;

use App\Services\AIContentService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AIContentServiceTourSuggestionTest extends TestCase
{
    public function test_international_content_prompts_use_the_supplied_business_profile_without_a_fixed_country(): void
    {
        $service = app(AIContentService::class);
        $audienceMethod = new \ReflectionMethod(AIContentService::class, 'defaultTargetAudience');
        $systemMethod = new \ReflectionMethod(AIContentService::class, 'buildSystemPrompt');

        $audience = $audienceMethod->invoke($service, 'international');
        $prompt = $systemMethod->invoke($service, 'A travel business in its configured markets', $audience, 'en', [], 'international');

        self::assertSame('international customers and relevant partners supported by the business profile', $audience);
        self::assertStringNotContainsString('Sri Lanka', $prompt);
        self::assertStringContainsString('verified destinations and services from the supplied facts', $prompt);
    }

    public function test_tour_helper_sends_only_trip_preferences_and_catalogue_and_parses_json_days(): void
    {
        config(['services.openai.api_key' => 'test-key']);
        $content = json_encode(['days' => [[
            'day_number' => 1,
            'stops' => [['kind' => 'destination', 'catalogue_id' => 'published-place']],
        ]]]);
        Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => $content]]],
        ])]);

        $result = app(AIContentService::class)->suggestTourItinerary(
            ['duration_days' => 1, 'start_date' => '2026-12-01', 'request' => 'Make it a relaxed garden trip.', 'preferences' => ['pace' => 'relaxed']],
            [['id' => 'published-place', 'name' => 'Kandy']]
        );

        self::assertSame(1, $result['days'][0]['day_number']);
        Http::assertSent(function (Request $request): bool {
            $prompt = json_decode($request['messages'][1]['content'], true);
            return $request->hasHeader('Authorization', 'Bearer test-key')
                && $prompt['trip']['request'] === 'Make it a relaxed garden trip.'
                && $prompt['trip']['preferences']['pace'] === 'relaxed'
                && $prompt['published_catalogue'][0]['id'] === 'published-place'
                && !array_key_exists('customer_id', $prompt['trip']);
        });
    }
}
