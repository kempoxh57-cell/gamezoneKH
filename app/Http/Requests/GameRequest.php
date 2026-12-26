<?php

namespace App\Http\Requests;

use App\Models\Game;
use App\Models\SystemRequirement;
use App\Services\GameReleases;
use App\Services\Media;
use App\Support\DownloadLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GameRequest extends FormRequest
{
    private ?string $driveId = null;

    public function driveId(): ?string
    {
        return $this->driveId;
    }

    protected function prepareForValidation(): void
    {
        $game = $this->route('game');
        $publishing = $this->routeIs('admin.games.version');
        $delivery = $this->input('delivery_type', $game?->delivery_type);

        // An omitted source keeps the saved link. Changing delivery explicitly can remove it.
        if (! $this->filled('download_url') && $game?->usesDownloadLink()
            && ! $this->hasFile('game_zip') && (! $this->filled('cloud_file_id') || $this->input('cloud_file_id') === $game->driveFileId())
            && ($publishing || in_array($delivery, ['link', 'bundle'], true))) {
            $this->merge(['download_url' => $game->download_url]);
        }
        $url = $this->input('download_url');
        if (! is_string($url) || ! DownloadLink::valid($url)) {
            return;
        }
        if (! $publishing && in_array($delivery, ['external', 'key'], true) && $url === $game?->download_url) {
            $this->merge(['download_url' => null]);

            return;
        }
        $this->driveId = DownloadLink::driveFileId($url);
        if ($this->driveId === null) {
            return;
        }
        if (! $this->filled('cloud_file_id')) {
            $this->merge(['cloud_file_id' => $this->driveId]);
        }
        if (! $publishing) {
            $this->merge(['delivery_type' => in_array($delivery, ['key', 'bundle'], true) ? 'bundle' : 'link']);
        }
    }

    public function rules(): array
    {
        $game = $this->route('game') ?? new Game;
        $publishing = $this->routeIs('admin.games.version');
        $link = ! $publishing && $this->input('delivery_type', $game->delivery_type) === 'link';
        $cloud = $this->filled('cloud_file_id');
        $rules = [
            'download_url' => [
                'bail', Rule::requiredIf($link), 'nullable', 'string', 'max:4096',
                function ($attribute, $value, $fail) use ($publishing) {
                    if (! DownloadLink::valid($value) || ($publishing && $this->driveId === null)) {
                        $fail('Paste an HTTPS link to one file. For Google Drive, copy the ZIP file link, not a folder link.');
                    }
                },
            ],
            'cloud_file_id' => [
                'bail', Rule::prohibitedIf($link && $this->driveId === null), 'nullable', 'string', 'max:180',
                $this->driveId !== null ? Rule::in([$this->driveId]) : 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/',
                'prohibits:game_zip',
            ],
            'game_zip' => [
                Rule::requiredIf($publishing && ! $cloud && ! $this->filled('download_url') && ! $game->archivePath()),
                Rule::prohibitedIf($link || $this->driveId !== null), 'nullable', ...explode('|', GameReleases::ZIP_RULE),
            ],
            'version' => [$publishing ? 'required' : 'nullable', 'string', 'max:40'],
            'file_size' => 'nullable|integer|min:1|max:5497558138880',
            'release_notes' => 'nullable|string|max:2000',
            'authorized' => Rule::when($publishing
                ? ($game->catalog_key || $cloud || ($game->cloud_file_id && ! $this->hasFile('game_zip')))
                : ($this->boolean('is_available') || $this->boolean('is_free') || ($cloud && $this->driveId === null)
                    || ($game->catalog_key && $this->hasFile('game_zip'))), 'accepted'),
        ];
        if ($publishing) {
            return $rules;
        }

        $image = ($game->exists ? 'nullable' : 'required').'|'.Media::RULE;
        $rules += [
            'title' => ['required', 'string', 'max:110', Rule::unique('games')->ignore($game)],
            'summary' => 'nullable|required_without:description|string|max:240',
            'description' => 'nullable|required_without:summary|string|max:16000',
            'developer' => 'nullable|string|max:100', 'publisher' => 'nullable|string|max:100', 'region' => 'nullable|string|max:90',
            'price' => 'required|numeric|decimal:0,2|between:0,100000', 'discount' => 'required|integer|min:0|max:95',
            'is_coming_soon' => 'sometimes|boolean',
            'release_date' => [Rule::requiredIf(! $this->boolean('is_coming_soon')), 'nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'trailer' => 'nullable|string|max:500',
            'edition' => 'nullable|string|max:120',
            'delivery_type' => ['sometimes', Rule::in($game->catalog_key ? ['external', 'link', 'key', 'zip', 'bundle'] : ['auto', 'external', 'link', 'key', 'zip', 'bundle'])],
            'is_available' => 'sometimes|boolean',
            'is_free' => 'sometimes|boolean',
            'cover' => $image, 'banner' => 'nullable|'.Media::RULE, 'screenshots' => 'sometimes|array|max:6', 'screenshots.*' => Media::RULE,
            'downloads_enabled' => 'sometimes|boolean',
            'download_filename' => ['nullable', 'string', 'max:160', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._ ()-]*\.zip\z/i'],
            'categories' => 'required|array|min:1', 'categories.*' => 'integer|exists:categories,id',
            'platforms' => 'required|array|min:1', 'platforms.*' => 'integer|exists:platforms,id',
        ];
        foreach (['minimum', 'recommended'] as $type) {
            $rules[$type] = 'sometimes|array:'.implode(',', SystemRequirement::SPECS);
            foreach (SystemRequirement::SPECS as $spec) {
                $rules["$type.$spec"] = 'nullable|string|max:160';
            }
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'title.unique' => 'This title already exists. Check Games and Trash for the existing listing.',
            'summary.required_without' => 'Add a summary or a description.',
            'description.required_without' => 'Add a description or a summary.',
            'categories.required' => 'Select at least one category.',
            'platforms.required' => 'Select at least one platform.',
            'release_date.required' => 'Enter a release date or mark this game as Coming Soon.',
            'authorized.accepted' => 'Confirm your distribution rights before offering downloads or enabling sales.',
            'download_url.required' => 'Paste your HTTPS download link or select Catalog listing only.',
            'game_zip.required' => 'Choose a private Google Drive ZIP link, a private S3 file ID or a ZIP upload.',
            'game_zip.prohibited' => 'Choose a download link or a ZIP upload, not both.',
            'cloud_file_id.in' => 'The cloud file ID conflicts with the Drive link. Leave the S3 field empty.',
            'cloud_file_id.prohibited' => 'Choose a download link or a private S3 file ID, not both.',
            'download_filename.regex' => 'Use a filename like Game-Setup.zip without a folder path.',
            'cloud_file_id.prohibits' => 'Choose either a ZIP upload or a cloud file ID.',
        ];
    }
}
