<?php

namespace Tests\Feature;

use App\Models\Region;
use App\Models\State;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_the_eight_regions_and_all_states(): void
    {
        $this->seed(RegionSeeder::class);

        $this->assertSame(8, Region::query()->count());
        $this->assertSame(32, State::query()->count());

        $counts = Region::query()->withCount('states')->pluck('states_count', 'name')->all();
        $this->assertSame([
            'Noreste' => 4, 'Noroeste' => 4, 'Sureste' => 7, 'Occidente' => 4,
            'Bajío' => 3, 'Centro Oriente' => 7, 'Huasteca' => 3, 'Centro Poniente' => 0,
        ], $counts);

        $this->assertSame('Centro Oriente', State::query()->where('code', 'CMX')->first()->region->name);
    }

    public function test_running_again_keeps_changes_made_in_the_app(): void
    {
        $this->seed(RegionSeeder::class);

        $poniente = Region::query()->where('code', 'CENTRO_PONIENTE')->first();
        State::query()->where('code', 'JAL')->update(['region_id' => $poniente->id, 'name' => 'Jalisco (renombrado)']);

        $this->seed(RegionSeeder::class);

        $this->assertSame(32, State::query()->count());
        $jalisco = State::query()->where('code', 'JAL')->first();
        $this->assertSame($poniente->id, $jalisco->region_id);
        $this->assertSame('Jalisco (renombrado)', $jalisco->name);
    }

    public function test_skips_states_already_created_by_hand_with_another_code(): void
    {
        $norte = Region::query()->create(['code' => 'NORTE', 'name' => 'Norte']);
        State::query()->create(['code' => 'NL', 'name' => 'Nuevo Leon', 'region_id' => $norte->id]);

        $this->seed(RegionSeeder::class);

        $this->assertSame(1, State::query()->where('name', 'like', 'Nuevo Le%')->count());
        $this->assertSame(32, State::query()->count());
    }
}
