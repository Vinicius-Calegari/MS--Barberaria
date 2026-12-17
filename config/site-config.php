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
