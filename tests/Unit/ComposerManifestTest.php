<?php

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Support\Str;

class ComposerManifestTest extends TestCase
{
    private function manifest()
    {
        return json_decode(file_get_contents(__DIR__ . '/../../composer.json'), true);
    }

    public function test_required_illuminate_packages_match_the_components_used_in_src()
    {
        $used = [];

        foreach (glob(__DIR__ . '/../../src/*.php') as $file) {
            preg_match_all('/\\\\?Illuminate\\\\([A-Za-z]+)\\\\/', file_get_contents($file), $matches);

            foreach ($matches[1] as $component) {
                $used[] = 'illuminate/' . Str::kebab($component);
            }
        }

        $required = array_values(array_filter(
            array_keys($this->manifest()['require']),
            function ($package) {
                return str_starts_with($package, 'illuminate/');
            }
        ));

        $used = array_unique($used);
        sort($used);
        sort($required);

        $this->assertNotEmpty($used);
        $this->assertSame($used, $required);
    }

    public function test_supported_range_constraints()
    {
        $require = $this->manifest()['require'];

        $this->assertSame('^8.2', $require['php']);

        foreach ($require as $package => $constraint) {
            if (str_starts_with($package, 'illuminate/')) {
                $this->assertSame('^12.0|^13.0', $constraint, $package);
            }
        }
    }
}
