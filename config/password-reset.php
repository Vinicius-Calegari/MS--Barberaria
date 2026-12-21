<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/mailer.php';

/*
 * "Esqueci minha senha": the customer gets a link that is valid for one hour
 * and works once. Only a SHA-256 of the token is stored. The answer on screen
 * is the same whether or not the e-mail has an account, so the form cannot be
 * used to find out who is a customer.
 */

const MS_RESET_MINUTOS = 60;
const MS_RESET_POR_CONTA = 3;   // links per account every 15 minutes
const MS_RESET_POR_IP = 10;     // requests per connection every hour

function msResetClientIp(): string
{
    $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    $ip = $forwarded !== '' ? trim(explode(',', $forwarded)[0]) : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return substr($ip, 0, 45);
}

/** Creates a link for this e-mail and sends it. Silent when the e-mail has no account or a limit was hit. */
function msResetRequest(PDO $pdo, string $email): void
{
    $ip = msResetClientIp();

    $st = $pdo->prepare('SELECT COUNT(*) FROM ms_senha_resets WHERE ip = ? AND criado_em > (NOW() - INTERVAL 1 HOUR)');
    $st->execute([$ip]);
    if ((int) $st->fetchColumn() >= MS_RESET_POR_IP) {
        error_log('Recuperação de senha: limite de pedidos por IP atingido.');
        return;
    }

    // TiDB compares text case-sensitively: match the e-mail however it was typed at sign-up.
    $st = $pdo->prepare('SELECT id, nome, email FROM usuarios WHERE LOWER(email) = LOWER(?) LIMIT 1');
    $st->execute([$email]);
    $usuario = $st->fetch();
    if (!$usuario) {
        error_log('Recuperação de senha: nenhum cadastro com o e-mail ' . msResetMaskEmail($email) . '.');
        return;
    }

    $st = $pdo->prepare('SELECT COUNT(*) FROM ms_senha_resets WHERE usuario_id = ? AND criado_em > (NOW() - INTERVAL 15 MINUTE)');
    $st->execute([$usuario['id']]);
    if ((int) $st->fetchColumn() >= MS_RESET_POR_CONTA) {
        error_log('Recuperação de senha: limite de links por conta atingido (usuário ' . $usuario['id'] . ').');
        return;
    }

    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO ms_senha_resets (usuario_id, token_hash, expira_em, ip) VALUES (?, ?, NOW() + INTERVAL ' . MS_RESET_MINUTOS . ' MINUTE, ?)')
        ->execute([$usuario['id'], hash('sha256', $token), $ip]);

    $link = msSiteUrl() . '/redefinir_senha.php?token=' . $token;
    [$html, $text] = msResetEmail((string) $usuario['nome'], $link);
    if (msSendMail((string) $usuario['email'], (string) $usuario['nome'], 'Sua nova senha na MS Barbearia', $html, $text)) {
        error_log('Recuperação de senha: e-mail enviado para o usuário ' . $usuario['id'] . '.');
    } else {
        error_log('Recuperação de senha: e-mail não enviado para o usuário ' . $usuario['id'] . '.');
    }
}

/** "ms***@mailinator.com": enough to recognise the address in the server log without storing it whole. */
function msResetMaskEmail(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($local, 0, 2) . '***@' . $domain;
}

/** The account a token belongs to, if the link is still valid. */
function msResetFind(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $st = $pdo->prepare(
        'SELECT r.id AS reset_id, u.id, u.nome, u.email
           FROM ms_senha_resets r
           JOIN usuarios u ON u.id = r.usuario_id
          WHERE r.token_hash = ? AND r.usado_em IS NULL AND r.expira_em > NOW()
          LIMIT 1'
    );
    $st->execute([hash('sha256', $token)]);
    $row = $st->fetch();
    return $row ?: null;
}

/** Saves the new password and closes every open link of that account. */
function msResetApply(PDO $pdo, array $conta, string $senha): void
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE usuarios SET senha = ? WHERE id = ?')
            ->execute([password_hash($senha, PASSWORD_DEFAULT), $conta['id']]);
        $pdo->prepare('UPDATE ms_senha_resets SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL')
            ->execute([$conta['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** @return array{0:string,1:string} HTML and plain-text bodies */
function msResetEmail(string $nome, string $link): array
{
    $primeiro = mb_convert_case(trim(explode(' ', trim($nome))[0] ?? ''), MB_CASE_TITLE, 'UTF-8');
    $oi = $primeiro !== '' ? 'Oi, ' . $primeiro . '.' : 'Oi.';
    $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $logo = msSiteUrl() . '/img/Logo.png';
    $min = MS_RESET_MINUTOS;

    $html = <<<HTML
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
          <p style="margin:0 0 12px;font-size:22px;font-weight:bold;">{$e($oi)}</p>
          <p style="margin:0 0 20px;">Recebemos um pedido para trocar a senha da sua conta na MS Barbearia. Toque no botão para criar uma senha nova.</p>
        </td></tr>
        <tr><td style="padding:0 32px;">
          <a href="{$e($link)}" style="display:inline-block;background:#b3202a;color:#ffffff;text-decoration:none;font-weight:bold;font-size:16px;padding:14px 26px;border-radius:10px;">Criar nova senha</a>
        </td></tr>
        <tr><td style="padding:22px 32px 28px;font-size:14px;line-height:1.6;color:#5b5a56;">
          <p style="margin:0 0 10px;">O link vale por {$min} minutos e só funciona uma vez.</p>
          <p style="margin:0 0 10px;">Se não foi você que pediu, pode ignorar este e-mail. Sua senha continua a mesma.</p>
          <p style="margin:0;word-break:break-all;">Se o botão não abrir, copie este endereço no navegador:<br><a href="{$e($link)}" style="color:#b3202a;">{$e($link)}</a></p>
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;

    $text = $oi . "\n\n"
        . "Recebemos um pedido para trocar a senha da sua conta na MS Barbearia.\n"
        . "Para criar uma senha nova, abra este link:\n" . $link . "\n\n"
        . 'O link vale por ' . $min . " minutos e só funciona uma vez.\n"
        . "Se não foi você que pediu, pode ignorar este e-mail. Sua senha continua a mesma.\n";

    return [$html, $text];
}
