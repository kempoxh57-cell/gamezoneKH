@extends('admin.layout')
@section('title', $game->exists ? 'Edit game' : 'Add game')
@section('content')
    <form class="stack" method="post" action="/admin/games{{ $game->exists ? '/' . $game->id : '' }}"
        enctype="multipart/form-data" data-game-editor="{{ $game->exists ? 'edit' : 'create' }}">
        @csrf
        @if ($game->exists)
            @method('put')
        @endif
        <section class="panel grid gap-5 md:grid-cols-2">
            <div class="md:col-span-2">
                <h3>Game details</h3>
                <small>Fields marked * are required. Enter a summary or a description. You can add the other details later.</small>
            </div>
            <label>Title *<input name="title" required maxlength="110" value="{{ old('title', $game->title) }}"></label>
            <label>Release date <span data-date-required>*</span><input type="date" name="release_date" min="1000-01-01" max="9999-12-31"
                value="{{ old('release_date', $game->release_date?->toDateString()) }}"></label>
            <label class="coming-soon-option md:col-span-2">
                <input type="checkbox" name="is_coming_soon" value="1" @checked(old('is_coming_soon', !session()->hasOldInput() && $game->is_coming_soon))>
                <span><strong><i data-lucide="clock"></i> Coming Soon</strong>
                    <small>List the game without a release date. Clear this option when you're ready to offer purchases or free downloads.</small>
                </span>
            </label>
            <label class="md:col-span-2">Summary
                <input name="summary" maxlength="240" placeholder="Leave blank to use the start of the description" value="{{ old('summary', $game->summary) }}">
            </label>
            <label class="md:col-span-2">Description
                <textarea name="description" maxlength="16000" placeholder="Leave blank to use the summary">{{ old('description', $game->description) }}</textarea>
            </label>
            @foreach (['categories' => $categories, 'platforms' => $platforms] as $name => $choices)
                <fieldset data-group="{{ $name }}">
                    <legend class="font-semibold">{{ ucfirst($name) }} *</legend>
                    <div class="game-choices">
                        @forelse ($choices as $choice)
                            <label><input type="checkbox" name="{{ $name }}[]" value="{{ $choice->id }}"
                                @checked(in_array($choice->id, (array) old($name, $game->$name->modelKeys())))> {{ $choice->name }}</label>
                        @empty
                            <a href="/admin/{{ $name }}" class="accent">Create {{ $name }} first</a>
                        @endforelse
                    </div>
                </fieldset>
            @endforeach
            <label><input type="checkbox" name="featured" value="1" @checked(old('featured', $game->featured))> Featured game</label>
        </section>
        <section class="panel grid gap-5 md:grid-cols-2">
            <div class="md:col-span-2">
                <h3>Artwork &amp; trailer</h3>
                <small>JPG, PNG or WebP up to 5 MB and 4096 × 4096 pixels each. You can select up to six screenshots.</small>
            </div>
            <label>Cover {{ $game->exists ? '' : '*' }}
                <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" @required(!$game->exists)>
            </label>
            <label>Banner
                <input type="file" name="banner" accept="image/jpeg,image/png,image/webp">
                @unless ($game->exists)<small>Leave blank to reuse the cover.</small>@endunless
            </label>
            <label>Screenshots<input type="file" name="screenshots[]" accept="image/jpeg,image/png,image/webp" multiple></label>
            <label>Trailer URL · YouTube or HTTPS MP4
                <input name="trailer" maxlength="500" value="{{ old('trailer', $game->trailer) }}">
            </label>
            <div data-trailer-preview class="md:col-span-2" aria-live="polite"></div>
            @if ($game->exists)
                <label><input type="checkbox" name="replace" value="1"> Replace existing screenshots</label>
            @endif
        </section>
        <section id="download-settings" class="panel stack scroll-mt-24">
            <div class="between flex-wrap">
                <div>
                    <h3>Pricing &amp; delivery</h3>
                    <small>Set any price (from $0.01 up, or tick Free for $0) and choose how buyers receive the game.</small>
                </div>
                <span class="tag" data-final-price>Final price: {{ $game->exists ? ($game->is_free ? 'Free ($0)' : usd($game->cost)) : '$0.00' }}</span>
            </div>

            <div class="editor-subgrid">
                <div class="editor-box stack">
                    <h4>1. Price &amp; Sales</h4>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label>Price (USD) *
                            <input type="number" name="price" required min="0" max="100000" step="0.01" value="{{ old('price', $game->price / 100) }}">
                        </label>
                        <label>Discount (%) *
                            <input type="number" name="discount" required min="0" max="95" value="{{ old('discount', $game->discount ?? 0) }}">
                        </label>
                    </div>
                    <input type="hidden" name="downloads_enabled" value="0">
                    <div class="editor-toggles">
                        <label class="toggle-card">
                            <input type="checkbox" name="is_available" value="1" @checked(old('is_available', $game->exists && $game->is_available))>
                            <span><strong>Enable sales</strong><small>Allow customers to buy at the price above</small></span>
                        </label>
                        <label class="toggle-card">
                            <input type="checkbox" name="is_free" value="1" @checked(old('is_free', $game->is_free))>
                            <span><strong>Free ($0)</strong><small>Signed-in users can add to library for free</small></span>
                        </label>
                        <label class="toggle-card">
                            <input type="checkbox" name="downloads_enabled" value="1" @checked(old('downloads_enabled', $game->downloads_enabled))>
                            <span><strong>Enable downloads</strong><small>Uncheck to pause all downloads for this game</small></span>
                        </label>
                        <label class="toggle-card">
                            <input type="checkbox" name="authorized" value="1" @checked(old('authorized', $game->exists && $game->is_available))>
                            <span><strong>Distribution rights</strong><small>I have permission to sell or share this game</small></span>
                        </label>
                    </div>
                    <div class="notice" data-sales-help>Sales require a price above $0 (for example $0.10) and matching inventory. For keys, save the game first and then <a class="accent" href="/admin/keys">import keys</a>.</div>
                </div>

                <div class="editor-box stack">
                    <h4>2. Game File / Delivery</h4>
                    <label>Delivery method
                        <select name="delivery_type">
                            @foreach (['external' => 'Catalog listing only', 'link' => 'Download link (Google Drive / URL)', 'key' => 'Activation key', 'zip' => 'Private ZIP upload', 'bundle' => 'Activation key + ZIP', 'auto' => 'Automatic (legacy)'] as $value => $label)
                                @continue($value === 'auto' && (!$game->exists || $game->catalog_key))
                                <option value="{{ $value }}" @selected(old('delivery_type', $game->exists ? $game->delivery_type : 'external') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Download link
                        <input type="url" name="download_url" maxlength="4096" placeholder="https://drive.google.com/file/d/…/view"
                            value="{{ old('download_url', $game->download_url) }}" autocomplete="off" spellcheck="false">
                        <small>For Google Drive: set the ZIP to <b>Restricted</b> and share with the store service account as Viewer.</small>
                        @unless (\App\Services\GoogleDrive::configured())
                            <small class="text-pink-300">Google Drive JSON missing: save it at <code>storage/app/private/google-drive.json</code>.</small>
                        @endunless
                    </label>
                    @if ($game->exists && $game->usesDownloadLink() && $game->hasDownload())
                        <div class="flex items-center flex-wrap gap-3">
                            <a class="btn secondary compact" href="{{ route('admin.games.test-download', $game, false) }}" rel="noreferrer">
                                <i data-lucide="download"></i>Test saved link
                            </a>
                            <small>Admin check without placing an order</small>
                        </div>
                    @endif
                    <label data-archive-field>Download filename
                        <input name="download_filename" maxlength="160" value="{{ old('download_filename', $game->download_filename) }}" placeholder="Game-Setup.zip">
                        <small>Optional custom filename for buyers (e.g. Game-Setup.zip)</small>
                    </label>
                    @if ($game->file_path && ! $game->usesDownloadLink())
                        <small>Current version {{ $game->version }} · {{ number_format($game->file_size) }} bytes · {{ $game->cloud_file_id ? 'Private S3 ID '.$game->cloud_file_id : 'Private local ZIP' }}</small>
                    @endif
                    @unless ($game->exists)
                        <label>Version<input name="version" maxlength="40" value="{{ old('version', '1.0.0') }}"></label>
                        <label data-archive-field>Private game ZIP · up to 2 GB<input type="file" name="game_zip" accept=".zip,application/zip"></label>
                        <div class="grid gap-4 md:grid-cols-2" data-archive-field>
                            @include('admin.cloud-zip')
                        </div>
                        <label data-archive-field>Release notes
                            <textarea name="release_notes" maxlength="2000">{{ old('release_notes') }}</textarea>
                        </label>
                    @endunless
                </div>
            </div>
        </section>
        <details class="panel" @if ($game->exists || $errors->any()) open @endif>
            <summary>Publisher, edition &amp; system requirements (optional)</summary>
            <div class="grid gap-5 md:grid-cols-2 mt-5">
                @foreach (['developer' => 100, 'publisher' => 100, 'edition' => 120, 'region' => 90] as $field => $limit)
                    <label>{{ ucfirst($field) }}<input name="{{ $field }}" maxlength="{{ $limit }}" value="{{ old($field, $game->$field) }}"></label>
                @endforeach
                @foreach (['minimum', 'recommended'] as $type)
                    <div class="stack">
                        <h3>{{ ucfirst($type) }} requirements</h3>
                        @foreach (App\Models\SystemRequirement::SPECS as $key)
                            <label>{{ $key }}<input name="{{ $type }}[{{ $key }}]" maxlength="160"
                                value="{{ old($type . '.' . $key, $game->requirements?->$type[$key] ?? '') }}"></label>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </details>
        <div data-game-errors role="alert" tabindex="-1" hidden></div>
        <button type="submit" class="btn primary">Save game</button>
    </form>
    @if ($game->exists && (! $game->usesDownloadLink() || $game->driveFileId() !== null))
        <section class="panel stack mt-6">
            <div class="between flex-wrap">
                <div>
                    <h3>Upload New Game Version</h3>
                    <small>Existing owners receive this update for free and get a notification. Ownership is preserved even if archived.</small>
                </div>
                <span class="tag">{{ $game->driveFileId() !== null ? 'v'.$game->version.' · Private Drive ZIP' : ($game->archivePath() ? 'v'.$game->version.' · '.$game->formatted_file_size : 'No archive yet') }}</span>
            </div>
            <form method="post" action="/admin/games/{{ $game->id }}/version" enctype="multipart/form-data" class="grid gap-4 md:grid-cols-2" data-version-editor>
                @csrf
                <label class="md:col-span-2">Google Drive download link
                    <input type="url" name="download_url" maxlength="4096" placeholder="https://drive.google.com/file/d/…/view" autocomplete="off" spellcheck="false">
                    <small>Use one source for this version. Paste a restricted Drive ZIP link, upload a ZIP or enter a private S3 ID.
                        @if ($game->driveFileId() !== null || $game->archivePath()) Leave all three blank to reuse the current file. @endif
                        Use Save game above to edit details without publishing a version.</small>
                </label>
                <label>New version tag<input type="text" name="version" required maxlength="40" placeholder="e.g. 1.1.0"></label>
                <label>Game ZIP file (.zip)<input type="file" name="game_zip" accept=".zip,application/zip"></label>
                @include('admin.cloud-zip')
                <label class="md:col-span-2">Release notes<textarea name="release_notes" placeholder="Bug fixes, DLC or performance improvements..."></textarea></label>
                <label><input type="checkbox" name="authorized" value="1" @required($game->catalog_key)> I am authorized to distribute this ZIP to owners. Required for private cloud files.</label>
                <div><button type="submit" class="btn primary">Publish Update</button></div>
            </form>
            @if ($game->versions->isNotEmpty())
                <h4>Version history</h4>
                @foreach ($game->versions as $ver)
                    <div class="data-row">
                        <span><b>v{{ $ver->version }}</b> · {{ $ver->formatted_file_size }} @if ($ver->release_notes) — {{ $ver->release_notes }} @endif</span>
                        <small>{{ $ver->created_at->format('d M Y H:i') }} @if ($ver->uploader) · {{ $ver->uploader->name }} @endif</small>
                    </div>
                @endforeach
            @endif
        </section>
    @endif
@endsection
