<?php

declare(strict_types=1);

namespace Tests\Feature\Ownership;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Separate cookie jars exercise the real web middleware, including encrypted cookies and CSRF. */
final class Browser
{
    public array $cookies = [];

    public ?string $csrf = null;

    public function __construct(private TestCase $test)
    {
        $this->send('GET', 'session')->assertOk()->assertJsonStructure(['csrf_token']);
    }

    public function send(string $method, string $path, array $data = [], array $headers = [], bool $form = false): TestResponse
    {
        // Start with an unhydrated Laravel store as PHP-FPM does, retaining the shared session handler.
        app('session')->driver()->flush();

        $response = $this->test->call($method, '/api/'.$path, $form ? $data : [], $this->cookies, [], $headers + [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => $form ? 'application/x-www-form-urlencoded' : 'application/json',
            'HTTP_ORIGIN' => url('/'),
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_X_CSRF_TOKEN' => $this->csrf ?? '',
        ], $form ? http_build_query($data) : json_encode((object) $data, JSON_THROW_ON_ERROR));

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getExpiresTime() && $cookie->getExpiresTime() <= now()->timestamp) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        $body = json_decode($response->getContent(), true);
        $this->csrf = $body['csrf_token'] ?? $this->csrf;

        return $response;
    }

    public static function submission(array $input = []): array
    {
        return [
            'adult' => true,
            'consent' => true,
            'confirmed_warnings' => [],
            'idempotency_key' => (string) Str::uuid(),
            'website' => '',
            'input' => $input + [
                'country' => 'BE',
                'track' => 'employee',
                'role' => 'process_operator',
                'age' => '25_34',
                'education' => 'bachelor',
                'experience' => '3_5',
                'effective_month' => '2026-03',
                'region' => 'flanders',
                'gross' => '4000',
                'period' => 'month',
                'weekly_hours' => '38',
                'full_time_hours' => '38',
            ],
        ];
    }

    public function submit(array $input = []): array
    {
        return $this->send('POST', 'entries', self::submission($input))->assertCreated()->json();
    }
}
