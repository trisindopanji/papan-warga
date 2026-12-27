<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HouseInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_array_inputs_are_rejected_and_old_input_renders_safely(): void
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Test']);
        $user = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $this->actingAs($user)->from('/rumah')->post('/rumah', ['code' => ['invalid'], 'address' => ['invalid']])->assertRedirect('/rumah')->assertSessionHasErrors(['code', 'address']);
        $this->withSession(['_old_input' => ['code' => ['invalid'], 'address' => ['invalid']]])->get('/rumah')->assertOk();
        $this->assertDatabaseCount('houses', 0);
    }
}
