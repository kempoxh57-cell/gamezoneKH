<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_customers_cannot_change_the_homepage(): void
    {
        $banner = Banner::factory()->create();
        $this->actingAs(User::factory()->create());
        $this->get('/admin/banners')->assertForbidden();
        $this->post('/admin/banners/save')->assertForbidden();
        $this->post("/admin/banners/save/$banner->id")->assertForbidden();
        $this->post("/admin/banners/$banner->id/move", ['position' => 0])->assertForbidden();
        $this->post("/admin/banners/$banner->id/visibility", ['active' => 0])->assertForbidden();
        $this->delete("/admin/banners/delete/$banner->id")->assertForbidden();
        $this->assertModelExists($banner);
    }

    public function test_create_replace_and_move_banners_in_display_order(): void
    {
        [$first, $second, $third, $replacement] = Game::factory()->count(4)->create();
        $this->get('/admin/banners')->assertOk()->assertSee('Choose a game');
        foreach ([$first, $second] as $game) {
            $this->post('/admin/banners/save', ['game_id' => $game->id, 'active' => 1])
                ->assertRedirect('/admin/banners')->assertSessionHasNoErrors();
        }
        $this->post('/admin/banners/save', ['game_id' => $third->id, 'position' => 0, 'active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSlides([$third->id, $first->id, $second->id]);
        $id = $first->bannerSlot->id;
        $this->get("/admin/banners?edit=$id")->assertOk()->assertSee('Edit banner')
            ->assertViewHas('games', fn ($games) => $games->count() === 2 && $games->contains($first));
        $this->post("/admin/banners/save/$id", ['game_id' => $replacement->id, 'active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSlides([$third->id, $replacement->id, $second->id]);
        $this->post("/admin/banners/$id/move", ['position' => 2])->assertSessionHasNoErrors();
        $this->assertSlides([$third->id, $second->id, $replacement->id]);
        $this->post("/admin/banners/$id/move", ['position' => -1])->assertSessionHasErrors('position');
        $this->delete("/admin/banners/delete/$id")->assertRedirect('/admin/banners');
        $this->assertModelExists($replacement);
        $this->assertSlides([$third->id, $second->id]);
        $this->assertSame([0, 1], Banner::inDisplayOrder()->pluck('position')->all());
    }

    public function test_offline_games_and_duplicates_are_excluded_and_all_slides_can_be_hidden(): void
    {
        $banner = Banner::factory()->create(['active' => true]);
        $archived = Game::factory()->create(['active' => false]);
        $demo = Game::factory()->create(['is_checkout_demo' => true]);
        Game::factory()->create();
        $this->get('/admin/banners')->assertOk()->assertViewHas('games', fn ($games) => $games->count() === 1);
        foreach ([$archived->id, $demo->id, $banner->game_id] as $gameId) {
            $this->post('/admin/banners/save', ['game_id' => $gameId, 'active' => 1])->assertSessionHasErrors('game_id');
        }
        $this->post("/admin/banners/$banner->id/visibility", ['active' => 0])->assertSessionHasNoErrors();
        $this->assertSlides([]);
        $this->get('/')->assertDontSee('No games available yet.')->assertDontSee('class="hero swiper"', false);
        $this->post("/admin/banners/$banner->id/visibility", ['active' => 1])->assertSessionHasNoErrors();
        $this->assertSlides([$banner->game_id]);
        $banner->game->update(['active' => false]);
        $this->assertSlides([]);
        $this->get('/admin/banners')->assertSee('Archived');
        $this->post("/admin/banners/$banner->id/visibility", ['active' => 1])->assertSessionHasErrors('active');
        $this->delete("/admin/banners/delete/$banner->id")->assertRedirect('/admin/banners');
        $this->assertSlides([]);
    }

    public function test_archived_banners_with_shared_positions_do_not_interfere_with_reordering(): void
    {
        $old = Banner::factory()->create([
            'game_id' => Game::factory()->create(['active' => false])->id, 'position' => 0, 'active' => false,
        ]);
        $first = Banner::factory()->create(['position' => 0]);
        $second = Banner::factory()->create(['position' => 1]);
        $this->get('/admin/banners')->assertOk()
            ->assertViewHas('archived', fn ($archived) => $archived->contains($old))
            ->assertViewHas('banners', fn ($rows) => $rows->modelKeys() === [$first->id, $second->id]);
        $this->post("/admin/banners/$second->id/move", ['position' => 0])->assertSessionHasNoErrors();
        $this->assertSlides([$second->game_id, $first->game_id]);
        $this->assertModelExists($old);
        $replacement = Game::factory()->create();
        $this->post("/admin/banners/save/$old->id", ['game_id' => $replacement->id, 'active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSlides([$second->game_id, $first->game_id, $replacement->id]);
    }

    public function test_artwork_can_be_overridden_and_reset_without_changing_the_game(): void
    {
        $game = Game::factory()->create();
        $payload = ['game_id' => $game->id, 'active' => 1];
        $this->post('/admin/banners/save', $payload + ['image' => UploadedFile::fake()->create('invalid.txt')])
            ->assertSessionHasErrors('image');
        $this->assertDatabaseCount('banners', 0);
        $this->post('/admin/banners/save', $payload + ['image' => UploadedFile::fake()->image('custom.jpg')])
            ->assertSessionHasNoErrors();
        $banner = $game->bannerSlot;
        $path = $banner->image_path;
        $this->assertStringStartsWith('/storage/banners/', $path);
        Storage::disk('public')->assertExists(substr($path, 9));
        $this->get('/')->assertOk()->assertSee('class="scene" src="'.$path.'"', false);
        $this->get("/admin/banners?edit=$banner->id")->assertOk()->assertSee($path);
        $this->post("/admin/banners/save/$banner->id", $payload)->assertSessionHasNoErrors();
        $this->assertSame($path, $banner->fresh()->image_path);
        $this->post("/admin/banners/save/$banner->id", $payload + ['reset_image' => 1])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing(substr($path, 9));
        $this->assertNull($banner->fresh()->image_path);
        $this->assertSame($game->banner, $game->fresh()->banner);
        $this->get('/')->assertSee('class="scene" src="'.$game->banner.'"', false);
        $this->post("/admin/banners/save/$banner->id", $payload + ['image' => UploadedFile::fake()->image('new.png')])
            ->assertSessionHasNoErrors();
        $this->delete("/admin/banners/delete/$banner->id")->assertRedirect('/admin/banners');
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    private function assertSlides(array $ids): void
    {
        $this->get('/')->assertOk()->assertViewHas('slides', fn ($slides) => $slides->pluck('id')->all() === $ids);
    }
}
