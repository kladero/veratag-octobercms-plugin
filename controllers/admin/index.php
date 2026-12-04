<?php

declare(strict_types=1);

?>
<script nonce="<?= e((string) (request()->attributes->get('csp_nonce') ?? '')) ?>">
window.veratagAdminConfig = <?= $bootstrapJson ?>;
</script>
<div id="veratag-admin-root"></div>
