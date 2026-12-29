<?php
// Saving and showing uploaded photos.

// Saves one uploaded image from $_FILES[$field] (or a multi-file entry) and returns its relative path.
// Throws RuntimeException with a user-facing message on bad input.
function save_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The upload failed. Please try again.');
    }
    if ($file['size'] > 6 * 1024 * 1024) {
        throw new RuntimeException('Each photo must be 6 MB or smaller.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($file['tmp_name'])) {
        throw new RuntimeException('Please upload a JPG, PNG or WebP photo.');
    }
    $dir = date('Y/m');
    if (!is_dir(UPLOAD_DIR . '/' . $dir)) mkdir(UPLOAD_DIR . '/' . $dir, 0775, true);
    $name = $dir . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException('Could not save the photo.');
    }
    return $name;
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

function file_tile(array $f, string $label = '', bool $canMakeFirst = false)
{ ?>
    <div class="file-tile">
      <img src="/file/<?= (int)$f['id'] ?>" alt="">
      <?php if ($label): ?><span class="tag"><?= e($label) ?></span><?php endif; ?>
      <div class="file-meta"><?= status_badge($f['status']) ?><?php if ($f['reject_reason']): ?><span class="small err-text"><?= e($f['reject_reason']) ?></span><?php endif; ?></div>
      <div class="file-actions">
        <?php if ($canMakeFirst && !$label && $f['kind'] === 'gallery'): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="act" value="first"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="link small">Make thumbnail</button></form>
        <?php endif; ?>
        <form method="post" class="inline" data-confirm="Delete this photo?"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="link small danger">Delete</button></form>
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
