<?php
// a view reaching into the host
use SampleHost\Core\View\AppShell;
?>
<p><?= AppShell::escape('x') ?></p>
