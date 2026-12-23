<?php [$ft, $fm] = $_SESSION['flash'] ?? ['', '']; unset($_SESSION['flash']); ?>
<div id="toasts" role="status" aria-live="polite"><?php if ($fm): ?><p class="toast is-<?= e($ft) ?>"><?= icon($ft === 'error' ? 'alert' : ($ft === 'ok' ? 'check' : 'bell')) ?><span><?= e($fm) ?></span></p><?php endif ?></div>
