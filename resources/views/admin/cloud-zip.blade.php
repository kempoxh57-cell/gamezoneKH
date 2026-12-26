<label>Private S3 file ID
    <input type="text" name="cloud_file_id" maxlength="180" placeholder="release-1.0.zip" value="{{ old('download_url') ? '' : old('cloud_file_id') }}">
    <small>For S3 only. Enter an object ID under game-zips/ or leave blank for Google Drive.</small>
</label>
<label>File size in bytes
    <input type="number" name="file_size" min="1" placeholder="Detect automatically" value="{{ old('file_size') }}">
    <small>If provided, the size must match the stored ZIP.</small>
</label>
