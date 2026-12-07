<?php
namespace App\Services;

use App\Database\Banco;

/**
 * Sugestão de NCM (8 dígitos). O Hermes só escolhe entre candidatos da tabela vigente;
 * o servidor valida e calcula o selo de origem. Casos duvidosos ficam com o revisor fiscal.
 *
 * Selos: automatico | revisar | revisao_obrigatoria | manual | extinto
 */
class NcmService
{
    private ?array $tabela = null;

    public function tabela(): array
    {
        if ($this->tabela === null) $this->tabela = Banco::ler('ncm_vigente');
        return $this->tabela;
    }

    public function buscarCodigo(?string $ncm): ?array
    {
        if (!$ncm) return null;
        foreach ($this->tabela()['itens'] ?? [] as $item) if ($item['ncm'] === $ncm) return $item;
        return null;
    }

    /** Autocomplete: só NCM vigente. */
    public function pesquisar(string $q): array
    {
        $qn = CatalogoService::normalizar($q);
        $digitos = preg_replace('/\D/', '', $q);
        $res = [];
        foreach ($this->tabela()['itens'] ?? [] as $item) {
            if (!$item['vigente']) continue;
            $alvo = CatalogoService::normalizar($item['descricao'] . ' ' . implode(' ', $item['caminho']));
            if (($digitos !== '' && str_starts_with(str_replace('.', '', $item['ncm']), $digitos)) || ($qn !== '' && str_contains($alvo, $qn))) {
                $res[] = $item;
            }
        }
        return array_slice($res, 0, 12);
    }

    public function sugerir(array $classe, array $material, CatalogoService $catalogo, string $modelo = 'regras-v1'): array
    {
        $attrs = $material['atributos'] ?: [];
        $valores = array_map(fn($a) => $a['valor'], $attrs);

        $escolhida = null;
        $alternativas = [];
        foreach ($classe['ncm_regras'] ?? [] as $regra) {
            $casa = true;
            foreach ($regra['quando'] as $k => $v) {
                if (($valores[$k] ?? null) !== $v) { $casa = false; break; }
            }
            if ($casa && $escolhida === null) $escolhida = $regra;
            elseif (!$casa && ($escolhida === null || $regra['ncm'] !== $escolhida['ncm'])) {
                $cond = [];
                foreach ($regra['quando'] as $k => $v) $cond[] = $this->nomeAtributo($classe, $k) . ' = ' . $v;
                $alternativas[$regra['ncm']] = ['ncm' => $regra['ncm'], 'motivo' => 'Valeria se ' . implode(' e ', $cond)];
            }
        }

        $faltando = null;
        if ($escolhida === null) {
            $semRegra = $classe['ncm_sem_regra'] ?? ['ncm' => null, 'confianca' => 0, 'texto' => 'Sem regra para esta classe.'];
            $escolhida = $semRegra + ['rgi' => ['RGI 1']];
            if (!empty($semRegra['pergunta']) && empty($valores[$semRegra['pergunta']])) {
                $faltando = [
                    'atributo' => $semRegra['pergunta'],
                    'pergunta' => 'Preciso saber ' . mb_strtolower($this->nomeAtributo($classe, $semRegra['pergunta'])) . ' para fechar o NCM.',
                ];
            }
        }
        unset($alternativas[$escolhida['ncm'] ?? '']);

        $ncm = $escolhida['ncm'] ?? null;
        $item = $this->buscarCodigo($ncm);
        $confianca = (float)($escolhida['confianca'] ?? 0);

        // Atributo usado na regra ainda sem revisão humana derruba a confiança
        foreach (($escolhida['quando'] ?? []) as $k => $v) {
            if (($attrs[$k]['origem'] ?? '') === 'ia') {
                $confianca = min($confianca, 0.86);
                $faltando = $faltando ?? ['atributo' => $k, 'pergunta' => 'O NCM depende de ' . mb_strtolower($this->nomeAtributo($classe, $k)) . ', que eu sugeri. Confirme no card.'];
            }
        }

        // Histórico da família: NCM dos itens da mesma classe já enviados ao RM
        // com os mesmos valores nos atributos que decidem o código.
        $historico = [];
        foreach ($catalogo->materiais(['status' => ['enviado_rm']]) as $m) {
            if ((int)$m['classe_id'] !== (int)$classe['id'] || empty($m['ncm']['ncm'])) continue;
            foreach (($escolhida['quando'] ?? []) as $k => $v) {
                if (($m['atributos'][$k]['valor'] ?? null) !== $v) continue 2;
            }
            $historico[$m['ncm']['ncm']] = ($historico[$m['ncm']['ncm']] ?? 0) + 1;
        }
        arsort($historico);
        $ncmHistorico = array_key_first($historico);
        $divergeHistorico = $ncm && $ncmHistorico && $ncmHistorico !== $ncm;
        if ($divergeHistorico) {
            $alternativas[$ncmHistorico] = ['ncm' => $ncmHistorico, 'motivo' => "Usado em {$historico[$ncmHistorico]} item(ns) da mesma família no RM"];
        }

        if (!$ncm) $selo = 'revisao_obrigatoria';
        elseif (!$item) { $selo = 'revisao_obrigatoria'; $faltando = ['atributo' => null, 'pergunta' => 'O código sugerido não está na tabela vigente.']; }
        elseif (!$item['vigente']) $selo = 'extinto';
        elseif ($confianca >= 0.90 && !$divergeHistorico) $selo = 'automatico';
        elseif ($confianca >= 0.70) $selo = 'revisar';
        else $selo = 'revisao_obrigatoria';

        return [
            'ncm' => $ncm,
            'descricao' => $item['descricao'] ?? null,
            'caminho' => $item['caminho'] ?? [],
            'confianca' => round($confianca, 2),
            'selo' => $selo,
            'rgi' => $escolhida['rgi'] ?? [],
            'justificativa' => $escolhida['texto'] ?? '',
            'alternativas' => array_values(array_map(function ($alt) {
                $it = $this->buscarCodigo($alt['ncm']);
                return $alt + ['descricao' => $it['descricao'] ?? null];
            }, $alternativas)),
            'historico_familia' => $ncmHistorico ? ['ncm' => $ncmHistorico, 'itens' => $historico[$ncmHistorico]] : null,
            'diverge_historico' => (bool)$divergeHistorico,
            'faltando' => $faltando,
            'modelo' => $modelo,
            'versao_tabela' => $this->tabela()['versao_tabela'] ?? '',
            'sugerido_em' => CatalogoService::agora(),
            'decisao' => null,
        ];
    }

    /** Decisão do revisor: aceitar a sugestão, escolher alternativa ou outro NCM vigente. */
    public function decidir(array $ncmAtual, string $acao, ?string $codigo, array $usuario): array
    {
        if ($acao === 'aceitar') {
            $codigo = $ncmAtual['ncm'];
        }
        $item = $this->buscarCodigo($codigo);
        if (!$item || !$item['vigente']) throw new \InvalidArgumentException('Escolha um NCM vigente.');
        return array_merge($ncmAtual, [
            'ncm' => $item['ncm'],
            'descricao' => $item['descricao'],
            'caminho' => $item['caminho'],
            'selo' => 'manual',
            'faltando' => null,
            'decisao' => [
                'acao' => $acao,
                'ncm_sugerido' => $ncmAtual['ncm'],
                'ncm_final' => $item['ncm'],
                'usuario' => $usuario['nome'],
                'quando' => CatalogoService::agora(),
            ],
        ]);
    }

    public static function bloqueiaRm(?array $ncm): ?string
    {
        $selo = $ncm['selo'] ?? 'revisao_obrigatoria';
        return match ($selo) {
            'automatico', 'manual' => null,
            'extinto' => 'O NCM saiu de vigência. Escolha um código vigente antes de enviar ao RM.',
            'revisar' => 'O NCM está como "Sugerido · revisar". Quem aprova precisa aceitar ou trocar o código.',
            default => 'O NCM precisa de revisão obrigatória na aprovação antes do envio ao RM.',
        };
    }

    private function nomeAtributo(array $classe, string $chave): string
    {
        foreach ($classe['atributos'] as $a) if ($a['chave'] === $chave) return $a['nome'];
        return $chave;
    }
}
