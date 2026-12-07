<?php
namespace App\Services;

use App\Database\Banco;

/**
 * Dicionário de classes, rascunhos/requisições de material, descrição padrão RM
 * e busca de duplicados. Todo dado que aparece no card vem daqui (nunca do texto do chat).
 */
class CatalogoService
{
    public const STATUS = ['rascunho', 'em_aprovacao', 'devolvida', 'aprovada', 'descartada', 'enviado_rm', 'erro_integracao'];

    // ---------------------------------------------------------------- utilidades

    public static function normalizar(string $texto): string
    {
        $t = mb_strtolower(trim($texto), 'UTF-8');
        $t = strtr($t, [
            'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','è'=>'e','ë'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n',
        ]);
        return preg_replace('/\s+/', ' ', $t);
    }

    /** MAIÚSCULAS sem acento (padrão do RM). */
    public static function padraoRm(string $texto): string
    {
        return mb_strtoupper(self::normalizar($texto), 'UTF-8');
    }

    public static function agora(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('America/Sao_Paulo')))->format('c');
    }

    // ---------------------------------------------------------------- classes

    public function classes(): array
    {
        $classes = Banco::ler('classes');
        foreach ($classes as &$c) {
            usort($c['atributos'], fn($a, $b) => $a['ordem'] <=> $b['ordem']);
        }
        return $classes;
    }

    public function classe(int $id): ?array
    {
        foreach ($this->classes() as $c) if ((int)$c['id'] === $id) return $c;
        return null;
    }

    /** Pontua as classes pelo texto livre. Retorna [classe, pontos] da melhor ou null. */
    public function identificarClasse(string $texto): ?array
    {
        $t = ' ' . self::normalizar($texto) . ' ';
        $melhor = null;
        $pontos = 0;
        foreach ($this->classes() as $c) {
            $p = 0;
            foreach ($c['palavras_chave'] as $palavra) {
                if (preg_match('/\b' . preg_quote(self::normalizar($palavra), '/') . 's?\b/u', $t)) {
                    $p += str_contains($palavra, ' ') ? 3 : 2;
                }
            }
            if (self::normalizar($c['nome']) !== '' && str_contains($t, self::normalizar($c['nome']))) $p += 5;
            if ($p > $pontos) { $pontos = $p; $melhor = $c; }
        }
        return $melhor ? [$melhor, $pontos] : null;
    }

    /**
     * Procura no texto valores das opções de cada atributo.
     * Retorna [chave => valor canônico]. Atributos livres (ex.: CA) usam padrão próprio.
     */
    public function extrairAtributos(array $classe, string $texto, ?string $focoChave = null): array
    {
        $t = ' ' . self::normalizar($texto) . ' ';
        $achados = [];
        $sinonimos = [
            'poliester' => ['poliester', 'pes', 'poli'],
            'verde neon' => ['verde neon', 'verde limao neon', 'verde fluorescente', 'verde'],
            'ziper' => ['ziper', 'ziperzinho', 'zip'],
            'com jugular' => ['com jugular', 'c/ jugular', 'jugular'],
            'sem jugular' => ['sem jugular'],
            'aco' => ['aco', 'metal', 'metalica'],
            'composite' => ['composite', 'composito', 'plastica', 'nao metalica'],
            'sem biqueira' => ['sem biqueira'],
            'saco 50 kg' => ['50 kg', '50kg', 'saco de 50'],
            'saco 25 kg' => ['25 kg', '25kg', 'saco de 25'],
            'nitrilica' => ['nitrilica', 'nitrilo', 'nitril'],
            'vaqueta' => ['vaqueta', 'couro vaqueta'],
            'couro' => ['couro'],
            'soldavel' => ['soldavel', 'agua fria'],
            'esgoto' => ['esgoto'],
        ];

        foreach ($classe['atributos'] as $a) {
            $chave = $a['chave'];
            if (!empty($a['livre'])) {
                if ($chave === 'ca' && preg_match('/\bca\s*(?:n[ºo°]?\.?\s*)?(\d{3,6})\b/u', $t, $m)) {
                    $achados[$chave] = $m[1];
                } elseif ($focoChave === $chave && preg_match('/^\s*(\d{3,6})\s*$/', $t, $m)) {
                    $achados[$chave] = $m[1];
                }
                continue;
            }
            // Opções mais longas primeiro (evita "Verde" ganhar de "Verde neon")
            $opcoes = $a['opcoes'];
            usort($opcoes, fn($x, $y) => mb_strlen($y[0]) <=> mb_strlen($x[0]));
            foreach ($opcoes as [$valor]) {
                $nv = self::normalizar($valor);
                $termos = $sinonimos[$nv] ?? [$nv];
                foreach ($termos as $termo) {
                    $curto = mb_strlen($termo) <= 3;
                    // Valores curtos (P, M, 2, A, 40...) só valem quando a pergunta é sobre este atributo
                    // ou quando aparecem com o nome do atributo ("tamanho G", "classe 3", "numero 42").
                    if ($curto && $focoChave !== $chave) {
                        $rotulos = array_unique([self::normalizar($a['nome']), self::normalizar($chave), 'tam', 'n', 'nº', 'numero', 'classe', 'tamanho']);
                        $ok = false;
                        foreach ($rotulos as $r) {
                            if (preg_match('/\b' . preg_quote($r, '/') . '\.?\s*' . preg_quote($termo, '/') . '\b/u', $t)) { $ok = true; break; }
                        }
                        // Tamanhos de roupa (GG, XG) e números de calçado são seguros sozinhos
                        if (!$ok && in_array($chave, ['tamanho', 'numero']) && mb_strlen($termo) >= 2 && preg_match('/(?<![\w\/])' . preg_quote($termo, '/') . '(?![\w\/])/u', $t)) $ok = true;
                        if (!$ok) continue;
                        $achados[$chave] = $valor;
                        continue 3;
                    }
                    if (preg_match('/(?<![\w])' . preg_quote($termo, '/') . '(?![\w])/u', $t)) {
                        $achados[$chave] = $valor;
                        continue 3;
                    }
                }
            }
        }
        return $achados;
    }

    // ---------------------------------------------------------------- descrição padrão RM

    /** Gera descrição curta (até 40 caracteres) e longa no padrão do RM. Só o servidor monta descrição. */
    public function gerarDescricao(array $classe, array $atributos): array
    {
        $partes = [['txt' => $classe['prefixo'], 'obrig' => true]];
        $longa = [];
        foreach ($classe['atributos'] as $a) {
            $valor = $atributos[$a['chave']]['valor'] ?? null;
            if ($valor === null || $valor === '') continue;
            $longa[] = self::padraoRm($a['nome']) . ': ' . self::padraoRm((string)$valor);
            if (!empty($a['fora_da_descricao'])) continue;
            if (!empty($a['livre'])) {
                $partes[] = ['txt' => ($a['abrev_prefixo'] ?? '') . $valor, 'obrig' => true];
                continue;
            }
            foreach ($a['opcoes'] as [$opcao, $abrev]) {
                if ($opcao === $valor) { $partes[] = ['txt' => $abrev, 'obrig' => !empty($a['obrigatorio'])]; break; }
            }
        }
        // Limite do RM: 40 caracteres. Sai primeiro o que é opcional, do fim para o começo.
        $montar = fn($ps) => self::padraoRm(implode(' ', array_column($ps, 'txt')));
        for ($i = count($partes) - 1; $i > 0 && mb_strlen($montar($partes)) > 40; $i--) {
            if (!$partes[$i]['obrig']) array_splice($partes, $i, 1);
        }
        $curta = $montar($partes);
        if (mb_strlen($curta) > 40) $curta = rtrim(mb_substr($curta, 0, 40));
        return [
            'curta' => $curta,
            'longa' => self::padraoRm($classe['nome']) . "\n" . implode(' · ', $longa),
        ];
    }

    // ---------------------------------------------------------------- materiais

    public function materiais(array $filtro = []): array
    {
        $lista = Banco::ler('materiais');
        if (!empty($filtro['status'])) {
            $st = (array)$filtro['status'];
            $lista = array_values(array_filter($lista, fn($m) => in_array($m['status'], $st)));
        }
        if (!empty($filtro['solicitante_id'])) {
            $lista = array_values(array_filter($lista, fn($m) => (int)$m['solicitante']['id'] === (int)$filtro['solicitante_id']));
        }
        if (!empty($filtro['q'])) {
            $q = self::normalizar($filtro['q']);
            $lista = array_values(array_filter($lista, function ($m) use ($q) {
                $alvo = self::normalizar(($m['descricao_curta'] ?? '') . ' ' . ($m['classe_nome'] ?? '') . ' ' . ($m['codigo_erp'] ?? '') . ' ' . ($m['ncm']['ncm'] ?? '') . ' #' . $m['id']);
                return str_contains($alvo, $q);
            }));
        }
        usort($lista, fn($a, $b) => strcmp($b['atualizado_em'], $a['atualizado_em']));
        return $lista;
    }

    public function material(int $id): ?array
    {
        foreach (Banco::ler('materiais') as $m) if ((int)$m['id'] === $id) return $m;
        return null;
    }

    public function salvar(array $material): array
    {
        $material['atualizado_em'] = self::agora();
        Banco::alterar('materiais', function (&$lista) use (&$material) {
            if (empty($material['id'])) {
                $material['id'] = Banco::proximoId($lista);
                $lista[] = $material;
                return;
            }
            foreach ($lista as $i => $m) {
                if ((int)$m['id'] === (int)$material['id']) { $lista[$i] = $material; return; }
            }
            $lista[] = $material;
        });
        return $material;
    }

    public function novoRascunho(array $classe, array $usuario): array
    {
        $m = [
            'id' => null,
            'classe_id' => $classe['id'],
            'classe_nome' => $classe['nome'],
            'classe_caminho' => $classe['grupo'] . ' › ' . $classe['subgrupo'],
            'unidade' => $classe['unidade'],
            'atributos' => [],
            'descricao_curta' => '',
            'descricao_longa' => '',
            'ncm' => null,
            'duplicados' => [],
            'status' => 'rascunho',
            'codigo_erp' => null,
            'solicitante' => ['id' => $usuario['id'], 'nome' => $usuario['nome']],
            'criado_em' => self::agora(),
            'historico' => [['quando' => self::agora(), 'quem' => $usuario['nome'], 'acao' => 'Rascunho criado pelo Hermes']],
        ];
        $m['atributos'] = [];
        return $this->salvar($m);
    }

    /** Aplica valores de atributos. $origem: usuario | ia | manual. */
    public function aplicarAtributos(array $material, array $valores, string $origem): array
    {
        $atual = $material['atributos'] ?: [];
        foreach ($valores as $chave => $valor) {
            if ($valor === null || $valor === '') { unset($atual[$chave]); continue; }
            $atual[$chave] = [
                'valor' => $valor,
                'origem' => $origem,
                'revisado' => $origem !== 'ia',
            ];
        }
        $material['atributos'] = $atual;
        return $material;
    }

    public function faltantes(array $classe, array $material): array
    {
        $faltam = [];
        foreach ($classe['atributos'] as $a) {
            if (!empty($a['obrigatorio']) && empty($material['atributos'][$a['chave']]['valor'])) $faltam[] = $a;
        }
        return $faltam;
    }

    /** Recalcula descrição, duplicados e NCM a partir do que está gravado. */
    public function recalcular(array $material, NcmService $ncm, bool $refazerNcm = true): array
    {
        $classe = $this->classe((int)$material['classe_id']);
        $desc = $this->gerarDescricao($classe, $material['atributos'] ?: []);
        $material['descricao_curta'] = $desc['curta'];
        $material['descricao_longa'] = $desc['longa'];
        $material['duplicados'] = $this->buscarSimilares($material);
        $decidido = in_array($material['ncm']['selo'] ?? '', ['manual'], true);
        if ($refazerNcm && !$decidido) $material['ncm'] = $ncm->sugerir($classe, $material, $this);
        $material['faltantes'] = array_map(fn($a) => $a['chave'], $this->faltantes($classe, $material));
        return $material;
    }

    /** Duplicados: mesma classe, itens já cadastrados no RM (ou em aprovação) com atributos muito parecidos. */
    public function buscarSimilares(array $material): array
    {
        $classe = $this->classe((int)$material['classe_id']);
        $meus = $material['atributos'] ?: [];
        if (count($meus) < 2) return [];
        $achados = [];
        foreach (Banco::ler('materiais') as $outro) {
            if ((int)$outro['id'] === (int)($material['id'] ?? 0)) continue;
            if ((int)$outro['classe_id'] !== (int)$material['classe_id']) continue;
            if (!in_array($outro['status'], ['enviado_rm', 'aprovada', 'em_aprovacao'], true)) continue;
            $iguais = 0; $comparados = 0; $diferencas = [];
            foreach ($classe['atributos'] as $a) {
                $k = $a['chave'];
                $v1 = $meus[$k]['valor'] ?? null;
                $v2 = $outro['atributos'][$k]['valor'] ?? null;
                if ($v1 === null || $v2 === null) continue;
                $comparados++;
                if ($v1 === $v2) $iguais++;
                else $diferencas[] = ['atributo' => $a['nome'], 'este' => $v1, 'existente' => $v2];
            }
            if ($comparados >= 2 && $iguais / $comparados >= 0.75) {
                $achados[] = [
                    'id' => $outro['id'],
                    'codigo_erp' => $outro['codigo_erp'],
                    'descricao_curta' => $outro['descricao_curta'],
                    'status' => $outro['status'],
                    'identico' => count($diferencas) === 0,
                    'diferencas' => $diferencas,
                ];
            }
        }
        usort($achados, fn($a, $b) => count($a['diferencas']) <=> count($b['diferencas']));
        return array_slice($achados, 0, 3);
    }

    public function registrar(array $material, string $quem, string $acao, ?string $detalhe = null): array
    {
        $material['historico'][] = array_filter(['quando' => self::agora(), 'quem' => $quem, 'acao' => $acao, 'detalhe' => $detalhe]);
        return $material;
    }

    // ---------------------------------------------------------------- resumo para o painel

    public function resumo(array $usuario): array
    {
        $todos = Banco::ler('materiais');
        $conta = array_fill_keys(self::STATUS, 0);
        foreach ($todos as $m) $conta[$m['status']] = ($conta[$m['status']] ?? 0) + 1;
        $meus = array_values(array_filter($todos, fn($m) => (int)$m['solicitante']['id'] === (int)$usuario['id'] && $m['status'] !== 'enviado_rm'));
        usort($meus, fn($a, $b) => strcmp($b['atualizado_em'], $a['atualizado_em']));
        $revisaoNcm = count(array_filter($todos, fn($m) => in_array($m['ncm']['selo'] ?? '', ['revisar', 'revisao_obrigatoria', 'extinto']) && !in_array($m['status'], ['descartada', 'enviado_rm', 'rascunho'])));

        // Série dos últimos 6 meses: enviados ao RM x pendentes (criados no mês e ainda não enviados)
        $meses = [];
        $base = new \DateTimeImmutable('first day of this month', new \DateTimeZone('America/Sao_Paulo'));
        for ($i = 5; $i >= 0; $i--) {
            $d = $base->modify("-$i month");
            $meses[$d->format('Y-m')] = ['mes' => $d->format('m/Y'), 'enviados' => 0, 'pendentes' => 0];
        }
        foreach ($todos as $m) {
            $k = substr($m['criado_em'], 0, 7);
            if (!isset($meses[$k]) || $m['status'] === 'descartada') continue;
            if ($m['status'] === 'enviado_rm') $meses[$k]['enviados']++; else $meses[$k]['pendentes']++;
        }

        return [
            'por_status' => $conta,
            'aguardando_aprovacao' => $conta['em_aprovacao'],
            'revisao_ncm' => $revisaoNcm,
            'itens_catalogo' => $conta['enviado_rm'],
            'meus_recentes' => array_slice($meus, 0, 5),
            'recentes' => array_slice(array_values(array_filter(
                (function ($l) { usort($l, fn($a, $b) => strcmp($b['atualizado_em'], $a['atualizado_em'])); return $l; })($todos),
                fn($m) => $m['status'] !== 'descartada'
            )), 0, 5),
            'serie' => array_values($meses),
        ];
    }
}
