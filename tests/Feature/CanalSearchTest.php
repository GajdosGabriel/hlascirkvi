<?php

namespace Tests\Feature;

use App\Models\Canal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_returns_only_published_canals_matching_title()
    {
        $visible = Canal::factory()->create(['title' => 'Farnosť Skúšobná']);
        $hidden = Canal::factory()->create(['title' => 'Farnosť Skrytá', 'published' => null]);
        $other = Canal::factory()->create(['title' => 'Zbor Iný']);
        Canal::factory()->create(['title' => 'Farnosť Prázdna']);

        foreach ([$visible, $hidden, $other] as $canal) {
            \App\Models\Post::factory()->create(['canal_id' => $canal->id]);
        }

        $this->getJson('/api/organization?search=Farnos')
            ->assertOk()
            ->assertExactJson(['data' => [['id' => $visible->id, 'title' => 'Farnosť Skúšobná']]]);
    }

    public function test_short_or_missing_term_returns_nothing()
    {
        Canal::factory()->create(['title' => 'Farnosť']);

        $this->getJson('/api/organization')->assertOk()->assertExactJson(['data' => []]);
        $this->getJson('/api/organization?search=F')->assertOk()->assertExactJson(['data' => []]);
    }
}
