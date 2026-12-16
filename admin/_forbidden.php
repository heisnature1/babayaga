<?php $pageTitle = 'Access denied'; $active = ''; require __DIR__ . '/_header.php'; ?>
<div class="card empty"><i class="bi bi-shield-lock"></i><h3>Access denied</h3><p>Your role (<?= e(label(current_admin()['role'])) ?>) doesn't have access to this module.</p><a class="btn btn-ghost" href="<?= url('admin/index.php') ?>">Back to dashboard</a></div>
<?php require __DIR__ . '/_footer.php';
