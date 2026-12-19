<?php

declare(strict_types=1);

/*
 * Time blocks set in the admin ("Bloquear horários").
 * Slots are on the hour, from MS_ABRE to MS_FECHA (exclusive): 9:00 to 18:00.
 */

const MS_ABRE = 9;
const MS_FECHA = 19;

/** Blocked slots of a day: ['18:00' => 'motivo', ...]. */
function msBlockedSlots(PDO $pdo, string $data): array
{
    $st = $pdo->prepare('SELECT hora_inicio, hora_fim, motivo FROM ms_bloqueios WHERE data = ?');
    $st->execute([$data]);
    $slots = [];
    foreach ($st->fetchAll() as $b) {
        for ($h = max(MS_ABRE, (int) $b['hora_inicio']); $h < min(MS_FECHA, (int) $b['hora_fim']); $h++) {
            $slots[sprintf('%02d:00', $h)] = (string) $b['motivo'];
        }
    }
    return $slots;
}

function msSlotBlocked(PDO $pdo, string $data, string $horario): bool
{
    return array_key_exists($horario, msBlockedSlots($pdo, $data));
}

/** "Dia todo", "A partir das 18h", "Das 12h às 14h". */
function msBlockLabel(int $inicio, int $fim): string
{
    if ($inicio <= MS_ABRE && $fim >= MS_FECHA) return 'Dia todo';
    if ($fim >= MS_FECHA) return 'A partir das ' . $inicio . 'h';
    if ($inicio <= MS_ABRE) return 'Até as ' . $fim . 'h';
    return 'Das ' . $inicio . 'h às ' . $fim . 'h';
}
