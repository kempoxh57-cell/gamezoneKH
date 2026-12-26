<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Game;
use App\Services\Media;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class BannerController extends Controller
{
    public function index(Request $request): View
    {
        $rows = Banner::inDisplayOrder()->with('game:id,title,banner_image,active,is_checkout_demo')->get();
        $edit = $request->filled('edit') ? $rows->findOrFail($request->integer('edit')) : null;
        [$banners, $archived] = $rows->partition(fn (Banner $banner) => $banner->canDisplay());
        $banners = $banners->values();
        $live = $banners->where('active', true);
        $games = Game::where('active', true)->where('is_checkout_demo', false)
            ->whereNotIn('id', $banners->except($edit ? [$edit->id] : [])->pluck('game_id'))
            ->orderBy('title')->get(['id', 'title', 'banner_image']);

        return view('admin.banners', compact('banners', 'archived', 'live', 'edit', 'games'));
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $request->validate([
            'game_id' => 'required|integer',
            'image' => 'nullable|'.Media::RULE,
            'reset_image' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
            'position' => 'nullable|integer|min:0',
        ]);

        $image = $request->hasFile('image') ? Media::store($request->file('image'), 'banners') : null;
        try {
            $replaced = DB::transaction(function () use ($request, $id, $image) {
                $game = Game::where('active', true)->where('is_checkout_demo', false)
                    ->lockForUpdate()->find($request->integer('game_id'));
                if (! $game) {
                    throw ValidationException::withMessages(['game_id' => __('Choose a game available in the store.')]);
                }

                $rows = $this->lockedBanners();
                $banner = $id === null ? new Banner : $rows->findOrFail($id);
                $others = $rows->except($id === null ? [] : [$id])->values();
                if ($others->contains('game_id', $game->id)) {
                    throw ValidationException::withMessages(['game_id' => __('This game already has a banner. Edit it in the list below.')]);
                }

                $old = $banner->image_path;
                if ($image || $request->boolean('reset_image') || $banner->game_id !== $game->id) {
                    $banner->image_path = $image;
                }
                $banner->game_id = $game->id;
                $banner->active = $request->boolean('active');
                $end = $others->filter(fn (Banner $row) => $row->canDisplay())->count();
                $position = $request->filled('position') ? min($request->integer('position'), $end)
                    : ($id === null ? $end : min($rows->search($banner), $end));
                $others->splice($position, 0, [$banner]);
                $this->saveOrder($others);

                return $old !== $banner->image_path ? $old : null;
            }, 3);
        } catch (Throwable $e) {
            $this->discardImage($image);
            throw $e;
        }
        $this->discardImage($replaced);

        return to_route('admin.banners.index')->with('success', $id ? 'Banner updated.' : 'Banner added.');
    }

    public function move(Request $request, int $id): RedirectResponse
    {
        $request->validate(['position' => 'required|integer|min:0']);
        DB::transaction(function () use ($request, $id) {
            $rows = $this->lockedBanners();
            $banner = $rows->findOrFail($id);
            abort_unless($banner->canDisplay(), 422);
            $others = $rows->except([$id])->values();
            $last = $others->filter(fn (Banner $row) => $row->canDisplay())->count();
            $others->splice(min($request->integer('position'), $last), 0, [$banner]);
            $this->saveOrder($others);
        }, 3);

        return to_route('admin.banners.index')->with('success', 'Banner order saved.');
    }

    public function visibility(Request $request, Banner $banner): RedirectResponse
    {
        $request->validate(['active' => 'required|boolean']);
        if ($request->boolean('active') && ! $banner->canDisplay()) {
            throw ValidationException::withMessages(['active' => __('Choose a game available in the store.')]);
        }
        $banner->update(['active' => $request->boolean('active')]);

        return to_route('admin.banners.index')->with('success', $banner->active ? 'Banner shown.' : 'Banner hidden.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $image = DB::transaction(function () use ($id) {
            $rows = $this->lockedBanners();
            $banner = $rows->findOrFail($id);
            $banner->delete();
            $this->saveOrder($rows->except([$id])->values());

            return $banner->image_path;
        }, 3);
        $this->discardImage($image);

        return to_route('admin.banners.index')->with('success', 'Banner removed.');
    }

    private function lockedBanners(): Collection
    {
        // Older catalogs may have archived games sharing positions with live slides.
        return Banner::inDisplayOrder()->with('game:id,active,is_checkout_demo')->lockForUpdate()->get()
            ->sortBy(fn (Banner $row) => ! $row->canDisplay())->values();
    }

    private function saveOrder(Collection $rows): void
    {
        foreach ($rows as $position => $row) {
            $row->position = $position;
            if ($row->isDirty()) {
                $row->save();
            }
        }
    }

    private function discardImage(?string $path): void
    {
        if ($path && str_starts_with($path, '/storage/banners/')) {
            Storage::disk('public')->delete(substr($path, strlen('/storage/')));
        }
    }
}
