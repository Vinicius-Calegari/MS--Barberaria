<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/site-config.php';

/*
 * E-mails about a booking, sent through Brevo (config/mailer.php):
 *   recebido    right after the client books ("waiting for the barbershop")
 *   confirmado  when the barbershop confirms it in the admin
 *   cancelado   when the barbershop cancels it in the admin
 *   lembrete    automatically, up to 24 hours before the time (health.php runs it)
 * A failed e-mail never blocks the booking: it is only written to the server log.
 */

const MS_LEMBRETE_HORAS = 24;      // remind when the time is at most this far away
const MS_LEMBRETE_MINIMO_MIN = 60; // and still at least this far away

/** Sends one booking e-mail. Returns true when Brevo accepted it. */
function msBookingNotify(PDO $pdo, int $agendamentoId, string $tipo): bool
{
    try {
        $st = $pdo->prepare('SELECT a.id, a.servico, a.data_agendamento, a.preco_cobrado, a.bc_pago, a.status, u.nome, u.email
            FROM agendamentos a JOIN usuarios u ON u.id = a.usuario_id WHERE a.id = ? LIMIT 1');
        $st->execute([$agendamentoId]);
        $ag = $st->fetch();
        if (!$ag || trim((string) $ag['email']) === '') {
            return false;
        }
        $tz = new DateTimeZone('America/Sao_Paulo');
        $quando = new DateTimeImmutable((string) $ag['data_agendamento'], $tz);
        if ($quando <= new DateTimeImmutable('now', $tz)) {
            return false; // nothing useful to say about a time that has passed
        }

        [$assunto, $html, $texto] = msBookingEmail($tipo, $ag, $quando);
        if (msSendMail((string) $ag['email'], (string) $ag['nome'], $assunto, $html, $texto)) {
            return true;
        }
        error_log('Agendamento ' . $agendamentoId . ': e-mail "' . $tipo . '" não enviado.');
    } catch (Throwable $e) {
        error_log('Agendamento ' . $agendamentoId . ': falha no e-mail "' . $tipo . '": ' . $e->getMessage());
    }
    return false;
}

/**
 * Sends the reminders that are due. Each booking is claimed with an UPDATE first,
 * so two requests at the same time never send the same reminder twice.
 */
function msBookingSendDueReminders(PDO $pdo, int $limite = 5): int
{
    $tz = new DateTimeZone('America/Sao_Paulo');
    $agora = new DateTimeImmutable('now', $tz);
    $de = $agora->modify('+' . MS_LEMBRETE_MINIMO_MIN . ' minutes')->format('Y-m-d H:i:s');
    $ate = $agora->modify('+' . MS_LEMBRETE_HORAS . ' hours')->format('Y-m-d H:i:s');

    $st = $pdo->prepare("SELECT id FROM agendamentos
        WHERE status <> 'cancelado' AND email_lembrete_em IS NULL AND data_agendamento BETWEEN ? AND ?
        ORDER BY data_agendamento LIMIT " . max(1, $limite));
    $st->execute([$de, $ate]);
    $claim = $pdo->prepare('UPDATE agendamentos SET email_lembrete_em = UTC_TIMESTAMP() WHERE id = ? AND email_lembrete_em IS NULL');

    $enviados = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $claim->execute([(int) $id]);
        if ($claim->rowCount() === 1 && msBookingNotify($pdo, (int) $id, 'lembrete')) {
            $enviados++;
        }
    }
    return $enviados;
}

/** "sábado, 27/12, às 14h30" */
function msBookingQuando(DateTimeImmutable $d): string
{
    $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $hora = (int) $d->format('i') === 0 ? $d->format('G\h') : $d->format('G\hi');
    return $dias[(int) $d->format('w')] . ', ' . $d->format('d/m') . ', às ' . $hora;
}

/** "hoje", "amanhã" or the weekday and date. */
function msBookingDiaRelativo(DateTimeImmutable $d): string
{
    $hoje = new DateTimeImmutable('today', $d->getTimezone());
    $dia = $d->setTime(0, 0);
    if ($dia == $hoje) {
        return 'hoje';
    }
    if ($dia == $hoje->modify('+1 day')) {
        return 'amanhã';
    }
    return msBookingQuando($d);
}

/** @return array{0:string,1:string,2:string} subject, HTML and plain text */
function msBookingEmail(string $tipo, array $ag, DateTimeImmutable $quando): array
{
    $servico = (string) $ag['servico'];
    $quandoTxt = msBookingQuando($quando);
    $hora = (int) $quando->format('i') === 0 ? $quando->format('G\h') : $quando->format('G\hi');
    $c = msConfig();
    $endereco = implode(', ', array_filter([$c['endereco'], $c['bairro'], msCidadeUf()], fn ($p) => $p !== ''));
    $agenda = msSiteUrl() . '/agendamento.php';
    $bc = (int) $ag['bc_pago'];
    $valor = $bc > 0
        ? 'Pago com ' . $bc . ' BarberCoins'
        : 'R$ ' . number_format((float) $ag['preco_cobrado'], 2, ',', '.') . ', pago na barbearia';

    switch ($tipo) {
        case 'recebido':
            $assunto = 'Recebemos seu pedido de horário';
            $titulo = 'Pedido recebido';
            $intro = 'Seu pedido de horário chegou. Quando a barbearia confirmar, você recebe outro e-mail.';
            $botao = 'Ver minha agenda';
            $nota = 'Se não puder ir, cancele pela sua agenda para liberar o horário para outra pessoa.';
            break;
        case 'confirmado':
            $assunto = 'Horário confirmado: ' . $quandoTxt;
            $titulo = 'Horário confirmado';
            $intro = 'A barbearia confirmou seu horário. Te esperamos lá.';
            $botao = 'Ver minha agenda';
            $nota = 'Se não puder ir, cancele pela sua agenda para liberar o horário para outra pessoa.';
            break;
        case 'cancelado':
            $assunto = 'Seu horário foi cancelado';
            $titulo = 'Horário cancelado';
            $intro = 'A barbearia precisou cancelar este horário. Se quiser, escolha outro dia pelo site.';
            $botao = 'Escolher outro horário';
            $nota = $bc > 0 ? 'As ' . $bc . ' BarberCoins que você usou voltaram para a sua conta.' : 'Qualquer dúvida, chame a barbearia no WhatsApp.';
            break;
        case 'lembrete':
            $relativo = msBookingDiaRelativo($quando);
            $assunto = in_array($relativo, ['hoje', 'amanhã'], true)
                ? 'Lembrete: ' . $relativo . ' às ' . $hora . ' na MS Barbearia'
                : 'Lembrete: ' . $quandoTxt . ' na MS Barbearia';
            $titulo = 'Seu horário é ' . (in_array($relativo, ['hoje', 'amanhã'], true) ? $relativo . ' às ' . $hora : $quandoTxt);
            $intro = 'Passando para lembrar do seu horário na MS Barbearia.';
            $botao = 'Ver minha agenda';
            $nota = 'Se não puder ir, cancele pela sua agenda para liberar o horário para outra pessoa.';
            break;
        default:
            throw new InvalidArgumentException('Tipo de e-mail desconhecido: ' . $tipo);
    }

    $linhas = [
        ['Serviço', $servico],
        ['Quando', ucfirst($quandoTxt)],
        ['Onde', $endereco],
        ['Valor', $valor],
    ];
    if ($tipo === 'cancelado') {
        array_pop($linhas); // nothing to pay any more
    }

    $primeiro = mb_convert_case(trim(explode(' ', trim((string) $ag['nome']))[0] ?? ''), MB_CASE_TITLE, 'UTF-8');
    $oi = $primeiro !== '' ? 'Oi, ' . $primeiro . '.' : 'Oi.';

    $html = msEmailLayout($titulo, $oi . ' ' . $intro, $linhas, $botao, $agenda, $nota);
    $texto = $titulo . "\n\n" . $oi . ' ' . $intro . "\n\n";
    foreach ($linhas as [$rotulo, $v]) {
        $texto .= $rotulo . ': ' . $v . "\n";
    }
    $texto .= "\n" . $botao . ': ' . $agenda . "\n\n" . $nota . "\n";

    return [$assunto, $html, $texto];
}

/** The same look as the password e-mail: white card, red stripe, logo, one button. */
function msEmailLayout(string $titulo, string $intro, array $linhas, string $botao, string $link, string $nota): string
{
    $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $logo = msSiteUrl() . '/img/Logo.png';

    $tabela = '';
    foreach ($linhas as [$rotulo, $valor]) {
        $tabela .= '<tr><td style="padding:9px 0;border-top:1px solid #ebe9e3;color:#5b5a56;font-size:14px;width:84px;vertical-align:top;">' . $e($rotulo) . '</td>'
            . '<td style="padding:9px 0;border-top:1px solid #ebe9e3;font-size:15px;font-weight:bold;color:#141414;">' . $e($valor) . '</td></tr>';
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<body style="margin:0;padding:0;background:#f6f5f2;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f5f2;padding:32px 12px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border:1px solid #dddbd4;border-radius:14px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;color:#141414;">
        <tr><td style="height:8px;line-height:8px;font-size:0;background:#b3202a;">&nbsp;</td></tr>
        <tr><td style="padding:28px 32px 8px;">
          <img src="{$e($logo)}" width="44" height="44" alt="MS Barbearia" style="display:block;border:0;">
        </td></tr>
        <tr><td style="padding:8px 32px 0;font-size:16px;line-height:1.6;">
          <p style="margin:0 0 12px;font-size:22px;font-weight:bold;">{$e($titulo)}</p>
          <p style="margin:0 0 18px;">{$e($intro)}</p>
        </td></tr>
        <tr><td style="padding:0 32px 22px;">
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0">{$tabela}</table>
        </td></tr>
        <tr><td style="padding:0 32px;">
          <a href="{$e($link)}" style="display:inline-block;background:#b3202a;color:#ffffff;text-decoration:none;font-weight:bold;font-size:16px;padding:14px 26px;border-radius:10px;">{$e($botao)}</a>
        </td></tr>
        <tr><td style="padding:22px 32px 28px;font-size:14px;line-height:1.6;color:#5b5a56;">
          <p style="margin:0;">{$e($nota)}</p>
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}
