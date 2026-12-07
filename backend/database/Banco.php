<?php
namespace App\Database;

/**
 * Armazenamento em arquivos JSON (backend/data), no mesmo padrão do Portal do Funcionário.
 * Na primeira execução, copia os exemplos versionados de backend/data/exemplos.
 * Para migrar para MySQL/PostgreSQL, use backend/database/create_tables.sql
 * e troque a implementação de ler()/gravar() mantendo as assinaturas.
 */
class Banco
{
    private static ?string $pasta = null;

    public static function pasta(): string
    {
        if (self::$pasta === null) {
            self::$pasta = dirname(__DIR__) . '/data';
            if (!is_dir(self::$pasta)) mkdir(self::$pasta, 0775, true);
        }
        return self::$pasta;
    }

    public static function prepararDadosIniciais(): void
    {
        $exemplos = self::pasta() . '/exemplos';
        if (!is_dir($exemplos)) return;
        foreach (glob($exemplos . '/*.json') as $arquivo) {
            $destino = self::pasta() . '/' . basename($arquivo);
            if (!is_file($destino)) @copy($arquivo, $destino);
        }
    }

    public static function ler(string $nome): array
    {
        $arquivo = self::pasta() . "/$nome.json";
        // Sem o arquivo gravado (ex.: backend/data sem permissão de escrita), lê o exemplo versionado
        if (!is_file($arquivo)) $arquivo = self::pasta() . "/exemplos/$nome.json";
        if (!is_file($arquivo)) return [];
        $fp = fopen($arquivo, 'r');
        flock($fp, LOCK_SH);
        $conteudo = stream_get_contents($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
        $dados = json_decode($conteudo ?: '[]', true);
        return is_array($dados) ? $dados : [];
    }

    public static function gravar(string $nome, array $dados): void
    {
        $arquivo = self::pasta() . "/$nome.json";
        $fp = @fopen($arquivo, 'c+');
        if ($fp === false) {
            throw new \RuntimeException('Sem permissão para gravar em backend/data. Rode: chmod 775 backend/data');
        }
        flock($fp, LOCK_EX);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    /** Lê, altera com o callback e grava de volta (retorna o que o callback devolver). */
    public static function alterar(string $nome, callable $fn)
    {
        $dados = self::ler($nome);
        $retorno = $fn($dados);
        self::gravar($nome, $dados);
        return $retorno;
    }

    public static function proximoId(array $lista, string $campo = 'id'): int
    {
        $max = 0;
        foreach ($lista as $item) $max = max($max, (int)($item[$campo] ?? 0));
        return $max + 1;
    }
}
