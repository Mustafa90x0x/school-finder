<?php

namespace Tests\Unit;

use App\Support\ModuleCatalog;
use Tests\TestCase;

class ModuleCatalogTest extends TestCase
{
    public function test_catalog_contains_twelve_modules(): void
    {
        $this->assertCount(12, ModuleCatalog::all());
    }

    public function test_keys_map_to_expected_codes(): void
    {
        $this->assertSame('M01', ModuleCatalog::keyToCode('dashboard'));
        $this->assertSame('M02', ModuleCatalog::keyToCode('leads'));
        $this->assertSame('M12', ModuleCatalog::keyToCode('communications'));
    }

    public function test_groups_define_three_sections(): void
    {
        $this->assertSame(['operations', 'growth', 'administration'], array_keys(ModuleCatalog::groups()));
    }

    public function test_each_module_has_route_icon_and_screens(): void
    {
        foreach (ModuleCatalog::all() as $code => $module) {
            $this->assertNotEmpty($module['route'], $code);
            $this->assertNotEmpty($module['icon'], $code);
            $this->assertGreaterThanOrEqual(1, $module['screens'], $code);
        }
    }
}