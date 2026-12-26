@extends('admin.layout')
@section('title', __('Homepage banners'))
@section('content')
    @php
        $selected = $games->find((int) old('game_id', $edit?->game_id));
        $first = $live->first();
        $preview = $selected ?? $first?->game;
        $custom = $selected ? ($selected->id === $edit?->game_id ? $edit->image_path : null) : $first?->image_path;
    @endphp
    <div class="banner-manager stack" data-banners lang="{{ app()->getLocale() }}"
        data-failure="{{ __('Could not save. Refresh and try again.') }}">
        <div class="banner-editor" id="banner-editor">
            <div class="banner-preview" data-banner-preview>
                <img @if($preview) src="{{ $custom ?? $preview->banner }}" @else hidden @endif alt="">
                <span class="banner-caption">
                    <i data-lucide="monitor"></i>
                    <span data-preview-label data-label="{{ __('Preview') }}">{{ !$selected && $first ? __('On homepage') : __('Preview') }}</span>
                </span>
                <div>
                    <div class="eyebrow"><span></span>{{ __('Spotlight') }}</div>
                    <h2 aria-live="polite">{{ $preview?->title ?? __('Choose a game') }}</h2>
                </div>
            </div>
            <form method="post" action="{{ route('admin.banners.save', $edit?->id) }}" enctype="multipart/form-data"
                data-banner-form data-game="{{ $edit?->game_id }}" data-game-row="{{ $edit?->id }}" data-custom="{{ $edit?->image_path }}">
                @csrf
                <div class="between">
                    <h2>{{ $edit ? __('Edit banner') : __('Add banner') }}</h2>
                    @if ($edit)
                        <a class="accent" href="{{ route('admin.banners.index') }}">{{ __('Cancel') }}</a>
                    @else
                        <a class="accent" href="/locale/{{ app()->isLocale('km') ? 'en' : 'km' }}">{{ app()->isLocale('km') ? 'English' : 'ខ្មែរ' }}</a>
                    @endif
                </div>
                @if ($edit && ! $edit->canDisplay())
                    <small>{{ __('Choose a replacement for :game.', ['game' => $edit->game->title]) }}</small>
                @endif
                @if ($games->isNotEmpty())
                    <div class="banner-picker">
                        <select name="game_id" aria-label="{{ __('Choose a game') }}" required>
                            <option value="">{{ __('Choose a game') }}</option>
                            @foreach ($games as $game)
                                <option value="{{ $game->id }}" data-art="{{ $game::thumbnail($game->banner) }}"
                                    @selected($selected?->is($game))>{{ $game->title }}</option>
                            @endforeach
                        </select>
                        <div data-picker hidden>
                            <button type="button" data-picker-button aria-expanded="false" aria-controls="banner-options">
                                <i data-lucide="gamepad-2"></i><span></span><i data-lucide="chevron-down"></i>
                            </button>
                            <div id="banner-options" hidden>
                                <input type="search" autocomplete="off" aria-label="{{ __('Search by game name') }}"
                                    placeholder="{{ __('Search by game name') }}">
                                <div data-choices></div>
                                <small hidden>{{ __('No matching games.') }}</small>
                            </div>
                        </div>
                    </div>
                    <div class="banner-upload">
                        <label class="btn secondary compact">
                            <i data-lucide="upload"></i>{{ __('Upload image') }}
                            <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
                        </label>
                        <div>
                            <small data-file>{{ __('Optional · JPG, PNG or WebP up to 5 MB') }}</small>
                            <button class="accent" type="button" data-clear hidden>{{ __('Clear file') }}</button>
                            <label data-reset @if(!$edit?->image_path) hidden @endif>
                                <input type="checkbox" name="reset_image" value="1"> {{ __('Use game artwork') }}
                            </label>
                        </div>
                    </div>
                    <div class="banner-checks">
                        <input type="hidden" name="active" value="0">
                        <label><input type="checkbox" name="active" value="1" @checked(old('active', $edit?->active ?? true))>
                            {{ __('Show on homepage') }}</label>
                        @if (!$edit || ! $edit->is($banners->first()))
                            <label><input type="checkbox" name="position" value="0" @checked(old('position') === '0')>
                                {{ __('Place first') }}</label>
                        @endif
                    </div>
                    <button type="submit" class="btn primary">
                        <i data-lucide="{{ $edit ? 'check' : 'plus' }}"></i>{{ $edit ? __('Save changes') : __('Add banner') }}
                    </button>
                @else
                    <p>{{ __('All available games are already listed. Edit a banner below or add a game.') }}</p>
                    <a href="/admin/games/create" class="btn secondary">{{ __('Add game') }}</a>
                @endif
            </form>
        </div>
        <section data-banner-list aria-label="{{ __('Slideshow order') }}">
            <div class="banner-list-heading between">
                <div>
                    <h2>{{ __('Slideshow order') }} <span>{{ __(':count live', ['count' => $live->count()]) }}</span></h2>
                    @if ($live->isEmpty())
                        <small>{{ __('The homepage slideshow is hidden until a banner is live.') }}</small>
                    @elseif ($banners->count() > 1)
                        <small>{{ __('Drag or use the arrows to reorder. Changes save automatically.') }}</small>
                    @endif
                </div>
                <a class="accent" href="/" target="_blank" rel="noopener">{{ __('View homepage') }} <i data-lucide="arrow-right"></i></a>
            </div>
            <ol class="banner-list">
                @foreach ($banners as $banner)
                    @php($game = $banner->game)
                    @php($visible = $banner->active)
                    <li data-row="{{ $banner->id }}" class="banner-row {{ $visible ? 'live' : '' }}">
                        <span class="banner-order">
                            @if ($banners->count() > 1)
                                <span draggable="true" data-grip aria-hidden="true"><i data-lucide="grip-vertical"></i></span>
                            @endif
                            {{ sprintf('%02d', $loop->iteration) }}
                        </span>
                        <a class="banner-item" href="{{ route('admin.banners.index', ['edit' => $banner->id]) }}">
                            <img src="{{ $game::thumbnail($banner->image_path ?? $game->banner) }}" loading="lazy" alt="">
                            <strong>{{ $game->title }}</strong>
                        </a>
                        <div class="banner-controls">
                            <form method="post" action="{{ route('admin.banners.visibility', $banner) }}" data-quick>
                                @csrf
                                <input type="hidden" name="active" value="{{ $visible ? 0 : 1 }}">
                                <button class="banner-status" aria-pressed="{{ $visible ? 'true' : 'false' }}"
                                    title="{{ $visible ? __('Hide from homepage') : __('Show on homepage') }}"
                                    aria-label="{{ ($visible ? __('Hide from homepage') : __('Show on homepage')).' · '.$game->title }}">
                                    <i data-lucide="{{ $visible ? 'eye' : 'eye-off' }}"></i>{{ $visible ? __('Live') : __('Hidden') }}
                                </button>
                            </form>
                            <form method="post" action="{{ route('admin.banners.move', $banner) }}" data-quick data-move>
                                @csrf
                                <button class="icon" name="position" value="{{ $loop->index - 1 }}" @disabled($loop->first)
                                    aria-label="{{ __('Move up').' · '.$game->title }}" title="{{ __('Move up') }}"><i data-lucide="arrow-up"></i></button>
                                <button class="icon" name="position" value="{{ $loop->index + 1 }}" @disabled($loop->last)
                                    aria-label="{{ __('Move down').' · '.$game->title }}" title="{{ __('Move down') }}"><i data-lucide="arrow-down"></i></button>
                            </form>
                            <a class="icon" href="{{ route('admin.banners.index', ['edit' => $banner->id]) }}"
                                title="{{ __('Edit banner') }}" aria-label="{{ __('Edit banner').' · '.$game->title }}"><i data-lucide="pencil"></i></a>
                            <form method="post" action="{{ route('admin.banners.destroy', $banner) }}"
                                data-confirm="{{ __('Remove the banner for :game? The game will stay in your store.', ['game' => $game->title]) }}">
                                @csrf
                                @method('delete')
                                <button class="icon" title="{{ __('Remove') }}" aria-label="{{ __('Remove').' · '.$game->title }}"><i data-lucide="trash-2"></i></button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
        @if ($archived->isNotEmpty())
            <details class="archived-banners">
                <summary>{{ __('Archived') }} ({{ $archived->count() }})</summary>
                @foreach ($archived as $banner)
                    <div class="between">
                        <strong>{{ $banner->game->title }}</strong>
                        <a class="accent" href="{{ route('admin.banners.index', ['edit' => $banner->id]) }}">{{ __('Edit banner') }}</a>
                        <form method="post" action="{{ route('admin.banners.destroy', $banner) }}"
                            data-confirm="{{ __('Remove the banner for :game? The game will stay in your store.', ['game' => $banner->game->title]) }}">
                            @csrf
                            @method('delete')
                            <button class="icon" aria-label="{{ __('Remove').' · '.$banner->game->title }}"><i data-lucide="trash-2"></i></button>
                        </form>
                    </div>
                @endforeach
            </details>
        @endif
    </div>
@endsection
