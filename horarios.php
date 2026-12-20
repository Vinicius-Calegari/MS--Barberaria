<?php

declare(strict_types=1);

/*
 * Free times as JSON, for the home page ("hoje ainda tem") and the booking
 * page's time buttons. The rules live in config/blocks.php: opening days and
 * hours, blocks, and how long each service takes.
 *
 * GET horarios.php?data=YYYY-MM-DD[&servico=Nome]   -> that day
 * GET horarios.php?proximo=1                        -> today, or the next day with a free time (up to 14 days)
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/blocks.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$tz = new DateTimeZone('America/Sao_Paulo');
$hoje = new DateTimeImmutable('today', $tz);
$agora = new DateTimeImmutable('now', $tz);

try {
    $pdo = getDBConnection();

    if (isset($_GET['proximo'])) {
        for ($i = 0; $i < 14; $i++) {
            $dia = $hoje->modify("+{$i} day");
            $horarios = msHorariosDoDia($pdo, $dia->format('Y-m-d'), null, $agora, $tz);
            $livres = array_values(array_filter($horarios, fn ($h) => $h['estado'] === 'livre'));
            if ($livres) {
                echo json_encode(['data' => $dia->format('Y-m-d'), 'hoje' => $i === 0, 'livres' => array_column($livres, 'horario')]);
                exit;
            }
        }
        echo json_encode(['data' => null, 'hoje' => false, 'livres' => []]);
        exit;
    }

    $data = trim((string) ($_GET['data'] ?? ''));
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $data, $tz);
    if (!$dia || $dia->format('Y-m-d') !== $data) {
        http_response_code(400);
        echo json_encode(['erro' => 'Data inválida.']);
        exit;
    }
    if ($dia < $hoje) {
        echo json_encode(['data' => $data, 'horarios' => [], 'erro' => 'Escolha hoje ou uma data futura.']);
        exit;
    }
    $servico = trim((string) ($_GET['servico'] ?? ''));
    if ($servico !== '') {
        $existe = $pdo->prepare('SELECT COUNT(*) FROM servicos WHERE nome = ? AND ativo = 1');
        $existe->execute([$servico]);
        if (!(int) $existe->fetchColumn()) {
            $servico = '';
        }
    }
    echo json_encode(['data' => $data, 'horarios' => msHorariosDoDia($pdo, $data, $servico !== '' ? $servico : null, $agora, $tz)]);
} catch (PDOException $e) {
    error_log('Falha ao consultar horários: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['erro' => 'Não foi possível consultar os horários agora.']);
}
