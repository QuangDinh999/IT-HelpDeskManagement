<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class SwaggerTest extends TestCase
{
    public function test_tc_api_01_swagger_uses_local_assets_and_documents_every_api_route(): void
    {
        $this->get('/docs')->assertOk()->assertSee('openapi.yaml');
        $this->get('/docs/openapi.yaml')->assertOk();
        $this->get('/docs/swagger-ui/swagger-ui-bundle.js')->assertOk();
        $this->get('/docs/swagger-ui/swagger-ui.css')->assertOk();
        $this->get('/docs/swagger-ui/LICENSE')->assertNotFound();

        $spec = Yaml::parseFile(base_path('docs/openapi.yaml'));
        $this->assertSame('bearer', $spec['components']['securitySchemes']['bearerAuth']['scheme']);
        $documented = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach (array_diff(array_keys($operations), ['parameters']) as $method) {
                $documented[] = strtoupper($method).' api/v1'.$path;
            }
        }

        $registered = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $registered[] = $method.' '.$route->uri();
            }
        }

        $this->assertEqualsCanonicalizing($registered, $documented);
    }
}
