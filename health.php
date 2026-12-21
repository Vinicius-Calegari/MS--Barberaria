<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

header('Content-Type: application/json; charset=UTF-8');

try {
    $pdo = getDBConnection();
    $pdo->query('SELECT 1');
    // Leave a timestamp so the admin ("Sistema") can show that the keep-awake watcher is working.
    try {
        $pdo->prepare("INSERT INTO ms_config (chave, valor) VALUES ('ultimo_ping', ?) ON DUPLICATE KEY UPDATE valor = IF(valor < ?, VALUES(valor), valor)")
            ->execute([gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() - 60)]);
    } catch (Throwable $e) {
        error_log('Healthcheck sem registro de visita: ' . $e->getMessage());
    }
    // The keep-awake watcher visits every few minutes: use it to send the e-mail reminders.
    // At most once every 4 minutes, so frequent health checks never do extra work.
    try {
        $claim = $pdo->prepare("INSERT INTO ms_config (chave, valor) VALUES ('ultimo_lembrete', ?) ON DUPLICATE KEY UPDATE valor = IF(valor < ?, VALUES(valor), valor)");
        $claim->execute([gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() - 240)]);
        if ($claim->rowCount() > 0) {
            require_once __DIR__ . '/config/booking-mail.php';
            $n = msBookingSendDueReminders($pdo);
            if ($n > 0) {
                error_log('Lembretes por e-mail enviados: ' . $n . '.');
            }
        }
    } catch (Throwable $e) {
        error_log('Lembretes por e-mail falharam: ' . $e->getMessage());
    }
    http_response_code(200);
    echo json_encode(['status' => 'ok'], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('Healthcheck falhou: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'unavailable'], JSON_UNESCAPED_SLASHES);
}
