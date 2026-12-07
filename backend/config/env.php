<?php
/**
 * Carrega backend/config/.env (se existir) e expõe env('CHAVE', 'padrão').
 * Variáveis definidas no servidor têm prioridade sobre o arquivo.
 */

function carregarEnv(): void
{
    static $carregado = false;
    if ($carregado) return;
    $carregado = true;

    $arquivo = __DIR__ . '/.env';
    if (!is_file($arquivo)) return;

    foreach (file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
        $linha = trim($linha);
        if ($linha === '' || $linha[0] === '#' || !str_contains($linha, '=')) continue;
        [$chave, $valor] = array_map('trim', explode('=', $linha, 2));
        $valor = trim($valor, "\"'");
        if (getenv($chave) === false) {
            putenv("$chave=$valor");
            $_ENV[$chave] = $valor;
        }
    }
}

function env(string $chave, $padrao = null)
{
    carregarEnv();
    $valor = getenv($chave);
    if ($valor === false || $valor === '') return $padrao;
    return $valor;
}
