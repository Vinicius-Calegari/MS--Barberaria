<?php

declare(strict_types=1);

/*
 * Address and photos edited in the admin ("Fotos e endereço").
 * Everything falls back to the original values, so the site keeps working
 * even before anything is saved, or if the database is unreachable.
 */

require_once __DIR__ . '/database.php';

const MS_UFS = [
    'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia',
    'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo', 'GO' => 'Goiás',
    'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais',
    'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco', 'PI' => 'Piauí',
    'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul',
    'RO' => 'Rondônia', 'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo',
    'SE' => 'Sergipe', 'TO' => 'Tocantins',
];

const MS_CONFIG_PADRAO = [
    'endereco' => 'R. Prof. Otaviano de Brito, 27',
    'bairro' => '',
    'cidade' => 'Ferros',
    'uf' => 'MG',
    'cep' => '',
    // Opening hours (edited in "Funcionamento").
    'dias_abertos' => '2,3,4,5,6',
    'hora_abre' => '9',
    'hora_fecha' => '19',
    'passo' => '30',
    'whatsapp' => '5531995262066',
];

/** Fixed photo slots: key => [label in the admin, original file, original alt text]. */
const MS_FOTOS_FIXAS = [
    'hero_1' => ['Início: foto grande', 'img/Corte.jpg', 'Barbeiro atendendo um cliente na MS Barbearia'],
    'hero_2' => ['Início: foto de cima, à direita', 'img/Pigmentacao.jpg', 'Degradê com pigmentação feito na MS'],
    'hero_3' => ['Início: foto de baixo, à direita', 'img/Nevou.jpg', 'Cabelo platinado com desenho, feito na MS'],
    'login' => ['Tela "Entrar"', 'img/Corte.jpg', 'Atendimento na MS Barbearia'],
    'cadastro' => ['Tela "Criar conta"', 'img/degrade.png', 'Degradê feito na MS Barbearia'],
];

function msPdoOrNull(): ?PDO
{
    static $pdo = false;
    if ($pdo === false) {
        try {
            $pdo = getDBConnection();
        } catch (Throwable) {
            $pdo = null;
        }
    }
    return $pdo;
}

function msConfig(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $cfg = MS_CONFIG_PADRAO;
    try {
        $pdo = msPdoOrNull();
        if ($pdo) {
            foreach ($pdo->query('SELECT chave, valor FROM ms_config') as $row) {
                if (array_key_exists($row['chave'], $cfg)) {
                    $cfg[$row['chave']] = (string) $row['valor'];
                }
            }
        }
    } catch (Throwable $e) {
        error_log('Falha ao ler configuração do site: ' . $e->getMessage());
    }
    return $cfg;
}

/** "Ferros, MG" */
function msCidadeUf(): string
{
    $c = msConfig();
    return trim($c['cidade'] . ($c['uf'] !== '' ? ', ' . $c['uf'] : ''));
}

/** "R. Prof. Otaviano de Brito, 27 · Centro · Ferros, MG" */
function msEnderecoLinha(): string
{
    $c = msConfig();
    return implode(' · ', array_filter([$c['endereco'], $c['bairro'], msCidadeUf()], fn($p) => $p !== ''));
}

/** Text used to find the place on a map. */
function msEnderecoBusca(): string
{
    $c = msConfig();
    $partes = array_filter([$c['endereco'], $c['bairro'], $c['cidade'], $c['uf'], $c['cep'], 'Brasil'], fn($p) => $p !== '');
    return implode(', ', $partes);
}

function msMapaLink(): string
{
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(msEnderecoBusca());
}

function msMapaEmbed(): string
{
    return 'https://www.google.com/maps?q=' . rawurlencode(msEnderecoBusca()) . '&output=embed';
}

/** Replaced photos: key => ['alt' => ..., 'v' => version]. No image bytes. */
function msFotosTrocadas(): array
{
    static $fotos = null;
    if ($fotos !== null) {
        return $fotos;
    }
    $fotos = [];
    try {
        $pdo = msPdoOrNull();
        if ($pdo) {
            foreach ($pdo->query('SELECT chave, alt, UNIX_TIMESTAMP(atualizado_em) v FROM ms_imagens') as $row) {
                $fotos[(string) $row['chave']] = ['alt' => (string) $row['alt'], 'v' => (int) $row['v']];
            }
        }
    } catch (Throwable $e) {
        error_log('Falha ao ler fotos do site: ' . $e->getMessage());
    }
    return $fotos;
}

/** URL of a photo slot: the replaced one if there is one, otherwise the original file. */
function msFotoUrl(string $chave, string $original): string
{
    $f = msFotosTrocadas()[$chave] ?? null;
    return $f ? 'imagem.php?k=' . rawurlencode($chave) . '&v=' . $f['v'] : $original;
}

function msFotoAlt(string $chave, string $original): string
{
    $f = msFotosTrocadas()[$chave] ?? null;
    return ($f && $f['alt'] !== '') ? $f['alt'] : $original;
}

/** Fixed slot helper: [url, alt]. */
function msFoto(string $chave): array
{
    [, $arquivo, $alt] = MS_FOTOS_FIXAS[$chave];
    return [msFotoUrl($chave, $arquivo), msFotoAlt($chave, $alt)];
}


/* ---------- opening hours and WhatsApp ---------- */

const MS_DIAS_SEMANA = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];

/** Days the barbershop opens, 0 = Sunday ... 6 = Saturday. */
function msDiasAbertos(): array
{
    $dias = [];
    foreach (explode(',', msConfig()['dias_abertos']) as $d) {
        if ($d !== '' && ctype_digit($d) && (int) $d <= 6) {
            $dias[(int) $d] = (int) $d;
        }
    }
    ksort($dias);
    return array_values($dias);
}

function msAbre(): int
{
    return max(0, min(22, (int) msConfig()['hora_abre']));
}

function msFecha(): int
{
    return max(msAbre() + 1, min(24, (int) msConfig()['hora_fecha']));
}

/** Minutes between the start of two bookable times: 30 or 60. */
function msPasso(): int
{
    return (int) msConfig()['passo'] === 60 ? 60 : 30;
}

/** "terça a sábado", "segunda, quarta e sexta" */
function msDiasTexto(): string
{
    $dias = msDiasAbertos();
    if (!$dias) {
        return 'sem dias de atendimento';
    }
    $runs = [];
    foreach ($dias as $d) {
        if ($runs && end($runs)[1] === $d - 1) {
            $runs[array_key_last($runs)][1] = $d;
        } else {
            $runs[] = [$d, $d];
        }
    }
    $partes = [];
    foreach ($runs as [$a, $b]) {
        if ($b - $a >= 2) {
            $partes[] = MS_DIAS_SEMANA[$a] . ' a ' . MS_DIAS_SEMANA[$b];
        } else {
            for ($d = $a; $d <= $b; $d++) {
                $partes[] = MS_DIAS_SEMANA[$d];
            }
        }
    }
    if (count($partes) === 1) {
        return $partes[0];
    }
    $ultimo = array_pop($partes);
    return implode(', ', $partes) . ' e ' . $ultimo;
}

/** "9h às 19h" */
function msHorarioTexto(): string
{
    return msAbre() . 'h às ' . msFecha() . 'h';
}

/** Digits only, with country code: 5531995262066 */
function msWhatsappDigitos(): string
{
    return preg_replace('/\D+/', '', msConfig()['whatsapp']) ?? '';
}

function msWhatsappLink(string $texto = ''): string
{
    return 'https://wa.me/' . msWhatsappDigitos() . ($texto !== '' ? '?text=' . rawurlencode($texto) : '');
}

/** "(31) 9 9526-2066" */
function msWhatsappFormatado(): string
{
    $n = msWhatsappDigitos();
    if (str_starts_with($n, '55')) {
        $n = substr($n, 2);
    }
    if (strlen($n) === 11) {
        return sprintf('(%s) %s %s-%s', substr($n, 0, 2), $n[2], substr($n, 3, 4), substr($n, 7));
    }
    if (strlen($n) === 10) {
        return sprintf('(%s) %s-%s', substr($n, 0, 2), substr($n, 2, 4), substr($n, 6));
    }
    return msWhatsappDigitos();
}

/** Brazilian phone typed by a client, as digits with country code, or '' if it cannot be used. */
function msTelefoneWhatsapp(string $telefone): string
{
    $n = preg_replace('/\D+/', '', $telefone) ?? '';
    if (strlen($n) === 10 || strlen($n) === 11) {
        return '55' . $n;
    }
    if (strlen($n) >= 12 && str_starts_with($n, '55')) {
        return $n;
    }
    return '';
}
