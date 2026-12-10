<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     *
     * @return void
     */
    public function testBasicTest()
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_force_https_generates_secure_urls(): void
    {
        config(['app.force_https' => true]);
        URL::forceRootUrl('http://example.test');

        try {
            (new AppServiceProvider($this->app))->boot();

            $this->assertSame('https://example.test/test', URL::to('/test'));
            $this->assertSame('https://example.test/test.css', URL::asset('test.css'));
        } finally {
            URL::forceScheme(null);
            URL::forceRootUrl(null);
        }
    }
}
