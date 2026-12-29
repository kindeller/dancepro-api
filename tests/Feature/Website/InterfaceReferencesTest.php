<?php

namespace Tests\Feature\Website;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class InterfaceReferencesTest extends TestCase
{
    public function test_literal_view_links_and_assets_resolve(): void
    {
        foreach (File::allFiles(resource_path('views')) as $view) {
            $contents = $view->getContents();
            // Ignore request->route(), notification routing and concatenated
            // names. Dynamic names are exercised by the browser/feature suites.
            preg_match_all('/(?<!->)(?<!::)\broute\(\s*([\'"])([^\'"]+)\1\s*[,)]/', $contents, $routes);
            foreach ($routes[2] as $name) {
                $this->assertTrue(Route::has($name), "{$view->getRelativePathname()} references missing route {$name}");
            }
            preg_match_all('/\basset\(\s*([\'"])([^\'"]+)\1\s*\)/', $contents, $assets);
            foreach ($assets[2] as $path) {
                $this->assertFileExists(public_path($path), "{$view->getRelativePathname()} references missing asset {$path}");
            }
        }
    }

    public function test_registered_controller_actions_exist(): void
    {
        foreach (Route::getRoutes() as $route) {
            $action = $route->getAction('controller');
            if (! is_string($action)) {
                continue;
            }
            $parts = explode('@', $action, 2);
            $controller = $parts[0];
            $method = $parts[1] ?? '__invoke';
            $this->assertTrue(class_exists($controller), "{$route->uri()}: missing controller {$controller}");
            $this->assertTrue(method_exists($controller, $method), "{$route->uri()}: missing method {$method}");
        }
    }
}
