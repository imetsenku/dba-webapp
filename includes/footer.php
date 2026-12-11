<?php
$log = $GLOBALS['_sql_log'] ?? [];
?>
    <?php if ($log): ?>
    <details class="sql-panel" <?= !empty($showSqlOpen) ? 'open' : '' ?>>
        <summary>Show SQL (<?= count($log) ?> statement<?= count($log) === 1 ? '' : 's' ?>)</summary>
        <?php foreach ($log as $i => $entry): ?>
            <div class="sql-block">
                <div class="sql-label">Query <?= $i + 1 ?> — <span class="sql-why"><?= h($entry['why'] ?? 'Runs this statement.') ?></span></div>
                <pre><?= h($entry['sql']) ?></pre>
                <?php if (!empty($entry['params'])): ?>
                    <div class="sql-params">Params: <?= h(json_encode(array_values($entry['params']), JSON_UNESCAPED_UNICODE)) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </details>
    <?php endif; ?>
</main>
<footer class="foot">
    buffet_reservation · MySQL 8 · PHP PDO · no login (v1)
</footer>
</body>
</html>
