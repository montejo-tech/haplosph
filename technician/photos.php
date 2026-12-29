<?php
// Photos and ID documents
// Address: /tech/photos
// Step 2: gallery photos (first approved one is the thumbnail), certificates and private ID documents.

$t = require_tech();
if (is_post()) {
    check_csrf();
    $act = input('act');
    try {
        if ($act === 'upload') {
            $kind = input('kind');
            if (!in_array($kind, ['gallery', 'certificate', 'id_front', 'selfie', 'clearance'], true)) throw new RuntimeException('Unknown upload type.');
            $isDocument = in_array($kind, ID_DOCUMENTS, true);
            $max = ['gallery' => MAX_GALLERY, 'certificate' => MAX_CERTS][$kind] ?? 1;
            $tooMany = "You can have up to $max " . ($kind === 'gallery' ? 'profile photos' : 'files') . ' here. Delete one first.';
            $files = uploaded_files('files');
            if (!$files) throw new RuntimeException('Please choose a photo first.');
            if (count($files) > $max) throw new RuntimeException($tooMany);

            // Save the new photos first. If anything below fails, they are deleted again.
            $newPaths = [];
            $oldPaths = [];
            try {
                foreach ($files as $f) $newPaths[] = save_image($f);
                db()->beginTransaction();
                $t = lock_technician((int)$t['id']);
                if ($isDocument) {
                    // A new document replaces the old one.
                    foreach (get_all('SELECT * FROM technician_files WHERE technician_id = ? AND kind = ?', [$t['id'], $kind]) as $old) {
                        if (document_locked($t, $old)) throw new RuntimeException(DOCUMENT_LOCKED_MESSAGE);
                        $oldPaths[] = $old['path'];
                        run_query('DELETE FROM technician_files WHERE id = ?', [$old['id']]);
                    }
                } else {
                    $have = (int)get_value("SELECT COUNT(*) FROM technician_files WHERE technician_id = ? AND kind = ? AND status <> 'rejected'", [$t['id'], $kind]);
                    if ($have + count($files) > $max) throw new RuntimeException($tooMany);
                }
                $sort = (int)get_value('SELECT COALESCE(MAX(sort_order), 0) FROM technician_files WHERE technician_id = ? AND kind = ?', [$t['id'], $kind]);
                foreach ($newPaths as $path) {
                    run_query('INSERT INTO technician_files (technician_id, kind, path, sort_order) VALUES (?,?,?,?)', [$t['id'], $kind, $path, ++$sort]);
                }
                if ($t['status'] === 'approved' && $kind === 'gallery') run_query('UPDATE technicians SET profile_updated_at = NOW() WHERE id = ?', [$t['id']]);
                db()->commit();
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                delete_photo_files($newPaths);
                throw $e;
            }
            delete_photo_files($oldPaths);
            flash(count($files) . ' photo' . (count($files) > 1 ? 's' : '') . ' uploaded. ' . ($isDocument ? '' : 'Customers see them after our team approves them.'));
        } elseif ($act === 'delete') {
            db()->beginTransaction();
            $t = lock_technician((int)$t['id']);
            $f = get_one('SELECT * FROM technician_files WHERE id = ? AND technician_id = ?', [(int)input('id'), $t['id']]);
            $locked = $f && document_locked($t, $f);
            if ($f && !$locked) run_query('DELETE FROM technician_files WHERE id = ?', [$f['id']]);
            db()->commit();
            if ($locked) throw new RuntimeException(DOCUMENT_LOCKED_MESSAGE);
            if ($f) {
                delete_photo_files([$f['path']]);
                flash('Photo deleted.');
            }
        } elseif ($act === 'first') {
            $f = get_one("SELECT * FROM technician_files WHERE id = ? AND technician_id = ? AND kind = 'gallery'", [(int)input('id'), $t['id']]);
            if ($f) { run_query("UPDATE technician_files SET sort_order = sort_order + 1 WHERE technician_id = ? AND kind = 'gallery'", [$t['id']]); run_query('UPDATE technician_files SET sort_order = 0 WHERE id = ?', [$f['id']]); flash('Thumbnail changed.'); }
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('/tech/photos');
}
$files = tech_files((int)$t['id']);

show_header('Photos & documents', 'tech');
?>
<?php if ($t['status'] === 'draft'): ?><ol class="steps"><li class="done">Profile</li><li class="on">Photos &amp; documents</li><li>Services &amp; prices</li><li>Review</li></ol><?php endif; ?>
<h1>Photos &amp; documents</h1>
<section class="card">
  <h2>Profile photos <span class="muted small">(<?= count($files['gallery']) ?>/<?= MAX_GALLERY ?>)</span></h2>
  <p class="warn small">Clear, front-facing photo. Neat and modest, no third-party logos. No personal information (phone number, social profile, address). <b>Your first photo is your thumbnail.</b></p>
  <div class="file-grid">
    <?php foreach ($files['gallery'] as $i => $f) file_tile($f, $i === 0 ? 'Thumbnail' : '', true); ?>
    <?php if (count($files['gallery']) < MAX_GALLERY) upload_tile('gallery', true); ?>
  </div>
</section>
<section class="card">
  <h2>Certificates <span class="muted small">(optional, up to <?= MAX_CERTS ?>)</span></h2>
  <p class="small muted">TESDA or training certificates. Customers can see these once approved.</p>
  <div class="file-grid"><?php foreach ($files['certificate'] as $f) file_tile($f); ?><?php if (count($files['certificate']) < MAX_CERTS) upload_tile('certificate', true); ?></div>
</section>
<section class="card">
  <h2>Verification documents</h2>
  <p class="small muted">Private. Only HaplosPH staff can see these. After you submit your application, you can change one only if our team asks.</p>
  <div class="file-grid">
    <?php foreach (['id_front' => 'Government ID', 'selfie' => 'Selfie holding your ID', 'clearance' => 'NBI / police clearance'] as $k => $label): ?>
      <div><p class="small"><b><?= $label ?></b></p><?php if ($files[$k]) file_tile($files[$k][0], '', false, !document_locked($t, $files[$k][0])); else upload_tile($k, false); ?></div>
    <?php endforeach; ?>
  </div>
</section>
<a class="btn full" href="<?= $t['status'] === 'draft' ? '/tech/pricing' : '/tech/profile' ?>"><?= $t['status'] === 'draft' ? 'Continue' : 'Done' ?></a>
<?php show_footer('tech');
