<?php
// Saving and showing uploaded photos.

// Saves one uploaded photo and returns its path inside uploads/.
// The photo is drawn again as a new JPG. This removes hidden details such as the GPS location where it was taken.
// Bad input throws a RuntimeException with a message for the user.
function save_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The upload failed. Please try again.');
    }
    if ($file['size'] > 6 * 1024 * 1024) {
        throw new RuntimeException('Each photo must be 6 MB or smaller.');
    }
    if (!function_exists('imagecreatefromjpeg')) {
        error_log('Photo upload needs the PHP "gd" extension. On your PC, use start.bat.');
        throw new RuntimeException('Photo upload is not available right now. Please try again later.');
    }
    $tmp = $file['tmp_name'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $size = @getimagesize($tmp);
    if (!$size || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new RuntimeException('Please upload a JPG, PNG or WebP photo.');
    }
    [$width, $height] = $size;
    if ($width * $height > 25000000) {
        throw new RuntimeException('That photo is too large. Please use one up to 25 megapixels.');
    }

    // Big photos use a lot of memory, so the server works on one at a time.
    if (!get_value("SELECT GET_LOCK('haplosph_photo', 20)")) {
        throw new RuntimeException('The server is busy. Please try again.');
    }
    try {
        if ($mime === 'image/jpeg') $photo = @imagecreatefromjpeg($tmp);
        elseif ($mime === 'image/png') $photo = @imagecreatefrompng($tmp);
        else $photo = @imagecreatefromwebp($tmp);
        if (!$photo) throw new RuntimeException('That photo could not be read. Please try another one.');

        // Copy it onto a white background, at most 2400 pixels on the longest side.
        $scale = min(1, 2400 / max($width, $height));
        $newWidth = max(1, (int)round($width * $scale));
        $newHeight = max(1, (int)round($height * $scale));
        $new = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($new, 0, 0, imagecolorallocate($new, 255, 255, 255));
        imagecopyresampled($new, $photo, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        unset($photo);

        // Phones save photos sideways with a "turn me" mark. The mark is removed, so turn the photo itself.
        $exif = $mime === 'image/jpeg' && function_exists('exif_read_data') ? @exif_read_data($tmp) : false;
        $turn = $exif['Orientation'] ?? 1;
        if (in_array($turn, [2, 4, 5, 7], true)) imageflip($new, $turn === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        $degrees = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$turn] ?? 0;
        if ($degrees) $new = imagerotate($new, $degrees, 0);

        $dir = date('Y/m');
        if (!is_dir(UPLOAD_DIR . '/' . $dir)) mkdir(UPLOAD_DIR . '/' . $dir, 0775, true);
        $name = $dir . '/' . bin2hex(random_bytes(16)) . '.jpg';
        if (!imagejpeg($new, UPLOAD_DIR . '/' . $name, 88)) {
            @unlink(UPLOAD_DIR . '/' . $name);
            throw new RuntimeException('Could not save the photo.');
        }
        return $name;
    } finally {
        get_value("SELECT RELEASE_LOCK('haplosph_photo')");
    }
}

// Deletes the photo files from uploads/. $paths comes from the "path" column.
function delete_photo_files(array $paths)
{
    foreach ($paths as $path) {
        $full = UPLOAD_DIR . '/' . $path;
        if (is_file($full) && !unlink($full)) error_log("Could not delete photo: $path");
    }
}

// Normalises $_FILES['x'] (single or multiple) into a list of file arrays.
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f) return [];
    if (!is_array($f['name'])) return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
    $out = [];
    foreach ($f['name'] as $i => $_) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

function file_url(?array $file): string
{
    return $file ? '/file/' . (int)$file['id'] : '/assets/avatar.svg';
}

function file_tile(array $f, string $label = '', bool $canMakeFirst = false, bool $canDelete = true)
{ ?>
    <div class="file-tile">
      <img src="/file/<?= (int)$f['id'] ?>" alt="">
      <?php if ($label): ?><span class="tag"><?= e($label) ?></span><?php endif; ?>
      <div class="file-meta"><?= status_badge($f['status']) ?><?php if ($f['reject_reason']): ?><span class="small err-text"><?= e($f['reject_reason']) ?></span><?php endif; ?></div>
      <div class="file-actions">
        <?php if ($canMakeFirst && !$label && $f['kind'] === 'gallery'): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="act" value="first"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="link small">Make thumbnail</button></form>
        <?php endif; ?>
        <?php if ($canDelete): ?><form method="post" class="inline" data-confirm="Delete this photo?"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="link small danger">Delete</button></form><?php endif; ?>
      </div>
    </div>
<?php }

function upload_tile(string $kind, bool $multiple)
{ ?>
    <form method="post" enctype="multipart/form-data" class="upload-tile">
      <?= csrf_field() ?><input type="hidden" name="act" value="upload"><input type="hidden" name="kind" value="<?= e($kind) ?>">
      <label><input type="file" name="files[]" accept="image/jpeg,image/png,image/webp" <?= $multiple ? 'multiple' : '' ?> data-autoupload><span>＋<br>Add image</span></label>
    </form>
<?php }
