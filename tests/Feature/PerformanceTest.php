<?php

namespace Tests\Feature;

use App\Support\Icons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The home page stays light: repeated icons are sent once, and links are prefetched on hover. */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_skills_band_sends_each_icon_path_once(): void
    {
        $this->importReference();
        $html = $this->get('/en')->assertOk()->getContent();

        $band = str($html)->betweenFirst('<section class="stackband"', '</section>')->toString();
        $laravel = 'd="'.e(Icons::all()['Laravel']['path']).'"';
        $this->assertSame(1, substr_count($band, $laravel), 'the Laravel path is defined once in the sprite');
        $this->assertSame(substr_count($band, 'class="tile"'), substr_count($band, '<use href="#ico-'), 'every tile draws from the sprite');
    }

    public function test_symbols_are_unique_and_unknown_icons_still_draw(): void
    {
        $sprite = (string) Icons::sprite(['Laravel', 'Laravel', null]);

        $this->assertSame(2, substr_count($sprite, '<symbol '));
        $this->assertStringContainsString('<circle', $sprite);
        $this->assertStringContainsString('id="'.str((string) Icons::use('Laravel'))->betweenFirst('href="#', '"').'"', $sprite);
    }

    public function test_public_pages_prefetch_links_but_never_the_dashboard(): void
    {
        $this->importReference();
        $html = $this->get('/ar')->assertOk()->getContent();

        $this->assertStringContainsString('<script type="speculationrules" nonce="', $html);
        $this->assertStringContainsString('"/admin*"', $html);
        $rules = str($html)->betweenFirst('<script type="speculationrules"', '</script>')->after('>')->toString();
        $this->assertIsArray(json_decode($rules, true, flags: JSON_THROW_ON_ERROR));
    }
}
