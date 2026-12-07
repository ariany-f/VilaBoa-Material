<?php
namespace App\Services;

use App\Database\Banco;

/**
 * Hermes: assistente de cadastro de materiais.
 *
 * O usuário descreve o material; o Hermes identifica a classe, preenche os atributos no rascunho,
 * gera a descrição padrão RM (pelo servidor), busca duplicados e sugere o NCM.
 * Pergunta uma coisa por vez. Tudo é gravado no banco e o card mostra o que está gravado.
 *
 * Três motores com as mesmas ferramentas:
 *   - mock      : regras locais, funciona sem chave (padrão)
 *   - remoto    : serviço do Hermes na VPS (HERMES_PROVIDER=remoto + HERMES_API_URL). Contrato em docs/hermes-vps.md
 *   - anthropic : Claude direto pela API (HERMES_PROVIDER=anthropic + ANTHROPIC_API_KEY)
 *
 * Eventos emitidos ($emit(evento, dados)), enviados ao front por SSE:
 *   conversa · tool · delta · opcoes · rascunho · fim · erro
 */
class HermesService
{
    public const ROTULOS = [
        'listar_classes'      => 'Consultando o dicionário de classes',
        'identificar_classe'  => 'Identificando a classe do material',
        'criar_rascunho'      => 'Criando o rascunho',
        'preencher_atributos' => 'Preenchendo os atributos no rascunho',
        'gerar_descricao'     => 'Gerando a descrição padrão RM',
        'buscar_similares'    => 'Buscando duplicados no RM',
        'sugerir_ncm'         => 'Classificando o NCM',
        'enviar_aprovacao'    => 'Enviando para aprovação',
    ];

    /** @var callable */
    private $emit;
    private int $seqTool = 0;

    public function __construct(private CatalogoService $catalogo, private NcmService $ncm) {}

    public function motor(): string
    {
        $p = env('HERMES_PROVIDER', 'mock');
        if ($p === 'remoto' && env('HERMES_API_URL')) return 'remoto';
        if ($p === 'anthropic' && env('ANTHROPIC_API_KEY')) return 'anthropic';
        return 'mock';
    }

    // ------------------------------------------------------------------ conversas

    public function conversas(array $usuario): array
    {
        $lista = array_values(array_filter(Banco::ler('conversas'), fn($c) => (int)$c['usuario_id'] === (int)$usuario['id']));
        usort($lista, fn($a, $b) => strcmp($b['atualizada_em'], $a['atualizada_em']));
        return array_map(fn($c) => [
            'id' => $c['id'], 'titulo' => $c['titulo'], 'material_id' => $c['material_id'], 'atualizada_em' => $c['atualizada_em'],
        ], $lista);
    }

    public function conversa(int $id, array $usuario): ?array
    {
        foreach (Banco::ler('conversas') as $c) {
            if ((int)$c['id'] === $id && (int)$c['usuario_id'] === (int)$usuario['id']) {
                $c['material'] = $c['material_id'] ? $this->catalogo->material((int)$c['material_id']) : null;
                return $c;
            }
        }
        return null;
    }

    private function salvarConversa(array $c): array
    {
        $c['atualizada_em'] = CatalogoService::agora();
        unset($c['material']);
        Banco::alterar('conversas', function (&$lista) use (&$c) {
            if (empty($c['id'])) { $c['id'] = Banco::proximoId($lista); $lista[] = $c; return; }
            foreach ($lista as $i => $x) if ((int)$x['id'] === (int)$c['id']) { $lista[$i] = $c; return; }
            $lista[] = $c;
        });
        return $c;
    }

    // ------------------------------------------------------------------ entrada principal

    public function conversar(array $usuario, ?int $conversaId, string $texto, callable $emit): void
    {
        $this->emit = $emit;
        $texto = trim(mb_substr($texto, 0, 2000));

        $conversa = $conversaId ? $this->conversa($conversaId, $usuario) : null;
        if (!$conversa) {
            $conversa = $this->salvarConversa([
                'id' => null, 'usuario_id' => $usuario['id'], 'material_id' => null,
                'titulo' => mb_substr($texto, 0, 60), 'pendente' => null, 'mensagens' => [],
                'criada_em' => CatalogoService::agora(),
            ]);
        }
        ($this->emit)('conversa', ['id' => $conversa['id'], 'motor' => $this->motor()]);

        $conversa['mensagens'][] = ['papel' => 'usuario', 'texto' => $texto, 'quando' => CatalogoService::agora()];
        $material = $conversa['material_id'] ? $this->catalogo->material((int)$conversa['material_id']) : null;

        $this->seqTool = 0;
        $ferramentas = [];
        $resposta = null;

        if ($this->motor() !== 'mock') {
            try {
                [$resposta, $material, $conversa] = $this->turnoClaude($usuario, $conversa, $material, $texto, $ferramentas);
            } catch (\Throwable $e) {
                $quem = $this->motor() === 'remoto' ? 'O serviço do Hermes (VPS)' : 'O Claude';
                ($this->emit)('erro', ['mensagem' => "$quem não respondeu ({$e->getMessage()}). Segui com o modo local."]);
                $resposta = null;
            }
        }
        if ($resposta === null) {
            [$resposta, $material, $conversa] = $this->turnoMock($usuario, $conversa, $material, $texto, $ferramentas);
        }

        $this->transmitir($resposta['texto']);
        if (!empty($resposta['opcoes'])) ($this->emit)('opcoes', ['opcoes' => $resposta['opcoes']]);

        $conversa['mensagens'][] = [
            'papel' => 'hermes',
            'texto' => $resposta['texto'],
            'opcoes' => $resposta['opcoes'] ?? [],
            'ferramentas' => $ferramentas,
            'quando' => CatalogoService::agora(),
        ];
        if ($material) {
            $conversa['material_id'] = $material['id'];
            $conversa['titulo'] = $material['classe_nome'] . ($material['descricao_curta'] ? ' · ' . $material['descricao_curta'] : '');
        }
        $conversa = $this->salvarConversa($conversa);
        ($this->emit)('fim', ['conversa_id' => $conversa['id']]);
    }

    // ------------------------------------------------------------------ ferramentas (comuns aos dois motores)

    private function ferramenta(string $nome, array &$lista, callable $fn)
    {
        $id = 't' . (++$this->seqTool);
        $rotulo = self::ROTULOS[$nome] ?? $nome;
        ($this->emit)('tool', ['id' => $id, 'nome' => $nome, 'rotulo' => $rotulo, 'estado' => 'executando']);
        usleep(180000); // dá tempo do chip aparecer antes do resultado
        $r = $fn();
        ($this->emit)('tool', ['id' => $id, 'nome' => $nome, 'rotulo' => $rotulo, 'estado' => 'concluido']);
        $lista[] = ['nome' => $nome, 'rotulo' => $rotulo];
        return $r;
    }

    private function atualizarCard(array $material): void
    {
        ($this->emit)('rascunho', ['material' => $material]);
    }

    /** Recalcula descrição, duplicados e NCM com chips de progresso. */
    private function recalcularComProgresso(array $material, array &$ferramentas): array
    {
        $classe = $this->catalogo->classe((int)$material['classe_id']);
        $material = $this->ferramenta('gerar_descricao', $ferramentas, function () use ($material, $classe) {
            $d = $this->catalogo->gerarDescricao($classe, $material['atributos'] ?: []);
            $material['descricao_curta'] = $d['curta'];
            $material['descricao_longa'] = $d['longa'];
            return $material;
        });
        $this->atualizarCard($material);
        $material = $this->ferramenta('buscar_similares', $ferramentas, function () use ($material) {
            $material['duplicados'] = $this->catalogo->buscarSimilares($material);
            return $material;
        });
        $material = $this->ferramenta('sugerir_ncm', $ferramentas, function () use ($material, $classe) {
            if (($material['ncm']['selo'] ?? '') !== 'manual') {
                $material['ncm'] = $this->ncm->sugerir($classe, $material, $this->catalogo, $this->motor() !== 'mock' ? env('HERMES_MODEL', $this->motor()) : 'regras-v1');
            }
            return $material;
        });
        $material['faltantes'] = array_map(fn($a) => $a['chave'], $this->catalogo->faltantes($classe, $material));
        $material = $this->catalogo->salvar($material);
        $this->atualizarCard($material);
        return $material;
    }

    /** Valida valores contra o dicionário. Retorna [validos, invalidos]. */
    private function validarValores(array $classe, array $valores): array
    {
        $ok = []; $erros = [];
        $porChave = [];
        foreach ($classe['atributos'] as $a) $porChave[$a['chave']] = $a;
        foreach ($valores as $k => $v) {
            if (!isset($porChave[$k])) { $erros[] = "Atributo desconhecido: $k"; continue; }
            $a = $porChave[$k];
            if (!empty($a['livre'])) { $ok[$k] = trim((string)$v); continue; }
            $achou = null;
            foreach ($a['opcoes'] as [$opcao]) {
                if (CatalogoService::normalizar($opcao) === CatalogoService::normalizar((string)$v)) { $achou = $opcao; break; }
            }
            if ($achou === null) $erros[] = "{$a['nome']}: \"$v\" não é uma opção válida (" . implode(', ', array_column($a['opcoes'], 0)) . ')';
            else $ok[$k] = $achou;
        }
        return [$ok, $erros];
    }

    private function enviarAprovacao(array $material, array $usuario, array &$ferramentas): array
    {
        return $this->ferramenta('enviar_aprovacao', $ferramentas, function () use ($material, $usuario) {
            $material['status'] = 'em_aprovacao';
            $material['enviado_aprovacao_em'] = CatalogoService::agora();
            $material = $this->catalogo->registrar($material, $usuario['nome'], 'Enviado para aprovação pelo chat');
            return $this->catalogo->salvar($material);
        });
    }

    // ------------------------------------------------------------------ motor local (regras)

    private function turnoMock(array $usuario, array $conversa, ?array $material, string $texto, array &$ferramentas): array
    {
        $tn = CatalogoService::normalizar($texto);
        $partes = [];

        if ($material && !in_array($material['status'], ['rascunho', 'devolvida'], true)) {
            return [['texto' => 'Este material já saiu do rascunho (' . str_replace('_', ' ', $material['status']) . '). Para cadastrar outro, comece uma nova conversa.', 'opcoes' => []], $material, $conversa];
        }

        // 1) Classe
        $criado = false;
        if (!$material) {
            $classe = null;
            foreach ($this->catalogo->classes() as $c) {
                if (CatalogoService::normalizar($c['nome']) === $tn) $classe = $c;
            }
            if (!$classe) {
                $achado = $this->ferramenta('identificar_classe', $ferramentas, fn() => $this->catalogo->identificarClasse($texto));
                $classe = $achado[0] ?? null;
            }
            if (!$classe) {
                $nomes = array_map(fn($c) => $c['nome'], $this->catalogo->classes());
                return [[
                    'texto' => 'Não encontrei esse material no dicionário de classes. Qual destes é o mais próximo?',
                    'opcoes' => $nomes,
                ], null, $conversa];
            }
            $material = $this->ferramenta('criar_rascunho', $ferramentas, fn() => $this->catalogo->novoRascunho($classe, $usuario));
            $conversa['material_id'] = $material['id'];
            $criado = true;
            $partes[] = "Classe identificada: **{$classe['nome']}** ({$classe['grupo']} › {$classe['subgrupo']}).";
        }
        $classe = $this->catalogo->classe((int)$material['classe_id']);

        // 2) Enviar para aprovação pelo chat
        if (!$criado && str_contains($tn, 'enviar para aprovacao')) {
            $faltam = $this->catalogo->faltantes($classe, $material);
            if ($faltam) {
                $a = $faltam[0];
                return [$this->pergunta($a, 'Ainda falta ' . mb_strtolower($a['nome']) . '.'), $material, $conversa];
            }
            $material = $this->enviarAprovacao($material, $usuario, $ferramentas);
            $this->atualizarCard($material);
            $conversa['pendente'] = null;
            return [['texto' => "Pronto. A requisição **#{$material['id']}** foi para aprovação. Você acompanha em Requisições.", 'opcoes' => []], $material, $conversa];
        }

        // 3) Atributos citados pelo usuário
        $foco = $conversa['pendente']['atributo'] ?? null;
        $doUsuario = $this->catalogo->extrairAtributos($classe, $texto, $foco);
        // Resposta a uma pergunta da IA que confirma uma sugestão ("pode ser", "isso", "sim")
        if ($foco && !isset($doUsuario[$foco]) && preg_match('/^(sim|isso|pode ser|ok|confirmo|manter)\b/u', $tn) && !empty($material['atributos'][$foco]['valor'])) {
            $doUsuario[$foco] = $material['atributos'][$foco]['valor'];
        }

        $sugeridos = [];
        $material = $this->ferramenta('preencher_atributos', $ferramentas, function () use ($material, $classe, $doUsuario, &$sugeridos) {
            $material = $this->catalogo->aplicarAtributos($material, $doUsuario, 'usuario');
            foreach ($classe['atributos'] as $a) {
                if (!empty($a['sugestao_ia']) && empty($material['atributos'][$a['chave']]['valor'])) {
                    $sugeridos[$a['chave']] = $a['sugestao_ia'];
                }
            }
            return $this->catalogo->aplicarAtributos($material, $sugeridos, 'ia');
        });
        $material = $this->catalogo->registrar($material, 'Hermes', 'Atributos atualizados pelo chat',
            implode(', ', array_map(fn($k, $v) => "$k=$v", array_keys($doUsuario + $sugeridos), $doUsuario + $sugeridos)) ?: null);
        $this->atualizarCard($material);

        $material = $this->recalcularComProgresso($material, $ferramentas);

        // 4) Resposta
        $nomeDe = fn($k) => current(array_filter($classe['atributos'], fn($a) => $a['chave'] === $k))['nome'] ?? $k;
        if ($doUsuario) {
            $partes[] = 'Anotei: ' . implode(', ', array_map(fn($k, $v) => $nomeDe($k) . ' ' . $v, array_keys($doUsuario), $doUsuario)) . '.';
        } elseif (!$criado && $foco) {
            $partes[] = 'Não consegui entender a resposta.';
        }
        if ($sugeridos) {
            $partes[] = 'Sugeri ' . implode(', ', array_map(fn($k, $v) => mb_strtolower($nomeDe($k)) . ' **' . $v . '**', array_keys($sugeridos), $sugeridos)) . '. Está em violeta no card: confira ou troque.';
        }

        if (!empty($material['duplicados'])) {
            $d = $material['duplicados'][0];
            $cod = $d['codigo_erp'] ? "**{$d['codigo_erp']}**" : "a requisição **#{$d['id']}**";
            if ($d['identico']) {
                $partes[] = "Atenção: $cod já existe com esses mesmos atributos ({$d['descricao_curta']}). Talvez você não precise cadastrar.";
            } else {
                $dif = implode(', ', array_map(fn($x) => mb_strtolower($x['atributo']) . " ({$x['existente']})", $d['diferencas']));
                $partes[] = "Achei um possível duplicado: $cod {$d['descricao_curta']}, que difere só em $dif.";
            }
        }

        $n = $material['ncm'] ?? null;
        if (!empty($n['ncm']) && empty($this->catalogo->faltantes($classe, $material))) {
            $pct = round($n['confianca'] * 100);
            $codigo = $n['ncm'];
            $partes[] = match ($n['selo']) {
                'automatico' => "NCM **$codigo** ($pct%), classificado automaticamente.",
                'manual' => "NCM **$codigo**, definido na aprovação.",
                'revisar' => !empty($n['faltando']['pergunta'])
                    ? "NCM sugerido **$codigo** ($pct%). {$n['faltando']['pergunta']}"
                    : "Sugeri o NCM **$codigo** ($pct%), mas ele precisa ser revisado na aprovação antes do envio ao RM.",
                default => "O NCM **$codigo** precisa de revisão obrigatória na aprovação.",
            };
        }

        $faltam = $this->catalogo->faltantes($classe, $material);
        if ($faltam) {
            $a = $faltam[0];
            $conversa['pendente'] = ['atributo' => $a['chave']];
            $p = $this->pergunta($a, implode(' ', $partes));
            return [$p, $material, $conversa];
        }

        $conversa['pendente'] = null;
        $partes[] = 'Os obrigatórios estão preenchidos. Revise o card e envie para aprovação quando estiver tudo certo.';
        return [['texto' => implode(' ', $partes), 'opcoes' => ['Enviar para aprovação']], $material, $conversa];
    }

    private function pergunta(array $atributo, string $antes = ''): array
    {
        $nome = mb_strtolower($atributo['nome']);
        if (!empty($atributo['livre'])) {
            $q = $atributo['chave'] === 'ca' ? 'Qual o número do CA (Certificado de Aprovação)?' : "Qual o valor de $nome?";
            return ['texto' => trim("$antes\n\n$q"), 'opcoes' => []];
        }
        $opcoes = array_column($atributo['opcoes'], 0);
        if (count($opcoes) <= 3) {
            $ult = array_pop($opcoes);
            $lista = $opcoes ? implode(', ', $opcoes) . ' ou ' . $ult : $ult;
            $opcoes[] = $ult;
            $q = "Qual $nome: $lista?";
        } else {
            $q = "Qual $nome?";
        }
        return ['texto' => trim("$antes\n\n$q"), 'opcoes' => $opcoes];
    }

    // ------------------------------------------------------------------ motor Claude (Anthropic)

    private function turnoClaude(array $usuario, array $conversa, ?array $material, string $texto, array &$ferramentas): array
    {
        $classesResumo = array_map(fn($c) => [
            'id' => $c['id'], 'nome' => $c['nome'], 'caminho' => $c['grupo'] . ' › ' . $c['subgrupo'],
        ], $this->catalogo->classes());

        $estado = $material ? $this->estadoParaModelo($material) : null;

        $system = "Você é o Hermes, assistente de cadastro de materiais da Vila Boa (Catálogo VB). "
            . "Fale em português do Brasil, na primeira pessoa, de forma direta e curta, sem jargão de TI. "
            . "Pergunte UMA coisa por vez (ex.: \"Qual a classe de refletividade: 2 ou 3?\") e ofereça as opções com a ferramenta oferecer_opcoes. "
            . "Regras: (1) use só classes e opções do dicionário (listar_classes); (2) grave tudo com as ferramentas: o card mostra o banco, não o seu texto; "
            . "(3) valor que o usuário não disse e você deduziu vai com origem \"ia\" para ele revisar; (4) nunca invente descrição: ela é gerada pelo servidor; "
            . "(5) depois de preencher, rode buscar_similares e sugerir_ncm e comente duplicados e NCM em uma frase; "
            . "(6) só use enviar_aprovacao se o usuário pedir explicitamente. Use **negrito** para códigos e nomes de classe.\n\n"
            . 'Classes disponíveis: ' . json_encode($classesResumo, JSON_UNESCAPED_UNICODE) . "\n"
            . 'Rascunho atual: ' . ($estado ? json_encode($estado, JSON_UNESCAPED_UNICODE) : 'nenhum (crie com criar_rascunho quando souber a classe)');

        $mensagens = [];
        foreach (array_slice($conversa['mensagens'], -16) as $m) {
            $papel = $m['papel'] === 'usuario' ? 'user' : 'assistant';
            if ($mensagens && end($mensagens)['role'] === $papel) {
                $mensagens[count($mensagens) - 1]['content'] .= "\n" . $m['texto'];
            } else {
                $mensagens[] = ['role' => $papel, 'content' => $m['texto']];
            }
        }
        if (!$mensagens || $mensagens[0]['role'] !== 'user') array_shift($mensagens);

        $tools = [
            ['name' => 'listar_classes', 'description' => 'Lista as classes do dicionário com atributos, se são obrigatórios e as opções válidas.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass()]],
            ['name' => 'criar_rascunho', 'description' => 'Cria o rascunho do material para a classe escolhida.', 'input_schema' => ['type' => 'object', 'properties' => ['classe_id' => ['type' => 'integer']], 'required' => ['classe_id']]],
            ['name' => 'preencher_atributos', 'description' => 'Grava valores de atributos no rascunho. Use os valores exatamente como nas opções. origem=usuario quando o usuário disse; origem=ia quando você deduziu.', 'input_schema' => ['type' => 'object', 'properties' => [
                'valores' => ['type' => 'object', 'description' => 'chave do atributo → valor', 'additionalProperties' => ['type' => 'string']],
                'origem' => ['type' => 'string', 'enum' => ['usuario', 'ia']],
            ], 'required' => ['valores', 'origem']]],
            ['name' => 'buscar_similares', 'description' => 'Recalcula a descrição padrão RM e busca itens parecidos já cadastrados.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass()]],
            ['name' => 'sugerir_ncm', 'description' => 'Sugere o NCM a partir da tabela vigente e retorna selo, confiança e justificativa.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass()]],
            ['name' => 'oferecer_opcoes', 'description' => 'Mostra botões de resposta abaixo da sua pergunta.', 'input_schema' => ['type' => 'object', 'properties' => ['opcoes' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['opcoes']]],
            ['name' => 'enviar_aprovacao', 'description' => 'Envia o rascunho para aprovação. Só quando o usuário pedir e não houver obrigatório faltando.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass()]],
        ];

        $opcoes = [];
        $textoFinal = '';
        for ($volta = 0; $volta < 8; $volta++) {
            $r = $this->chamarModelo($system, $mensagens, $tools, $conversa, $usuario);
            $mensagens[] = ['role' => 'assistant', 'content' => $r['content']];
            $resultados = [];
            foreach ($r['content'] as $bloco) {
                if ($bloco['type'] === 'text') $textoFinal .= ($textoFinal ? "\n\n" : '') . $bloco['text'];
                if ($bloco['type'] !== 'tool_use') continue;
                $entrada = $bloco['input'] ?? [];
                $saida = null;
                switch ($bloco['name']) {
                    case 'listar_classes':
                        $saida = $this->ferramenta('listar_classes', $ferramentas, fn() => array_map(fn($c) => [
                            'id' => $c['id'], 'nome' => $c['nome'],
                            'atributos' => array_map(fn($a) => ['chave' => $a['chave'], 'nome' => $a['nome'], 'obrigatorio' => $a['obrigatorio'], 'opcoes' => !empty($a['livre']) ? 'texto livre' : array_column($a['opcoes'], 0)], $c['atributos']),
                        ], $this->catalogo->classes()));
                        break;
                    case 'criar_rascunho':
                        $classe = $this->catalogo->classe((int)($entrada['classe_id'] ?? 0));
                        if (!$classe) { $saida = ['erro' => 'Classe inexistente']; break; }
                        if ($material) { $saida = ['erro' => 'Já existe rascunho nesta conversa', 'rascunho' => $this->estadoParaModelo($material)]; break; }
                        $material = $this->ferramenta('criar_rascunho', $ferramentas, fn() => $this->catalogo->novoRascunho($classe, $usuario));
                        $conversa['material_id'] = $material['id'];
                        $this->atualizarCard($material);
                        $saida = $this->estadoParaModelo($material);
                        break;
                    case 'preencher_atributos':
                        if (!$material) { $saida = ['erro' => 'Crie o rascunho primeiro']; break; }
                        $classe = $this->catalogo->classe((int)$material['classe_id']);
                        [$validos, $erros] = $this->validarValores($classe, (array)($entrada['valores'] ?? []));
                        $origem = ($entrada['origem'] ?? 'usuario') === 'ia' ? 'ia' : 'usuario';
                        $material = $this->ferramenta('preencher_atributos', $ferramentas, fn() => $this->catalogo->aplicarAtributos($material, $validos, $origem));
                        $material = $this->catalogo->registrar($material, 'Hermes', 'Atributos atualizados pelo chat');
                        $material = $this->recalcularComProgresso($material, $ferramentas);
                        $saida = ['erros' => $erros, 'rascunho' => $this->estadoParaModelo($material)];
                        break;
                    case 'buscar_similares':
                    case 'sugerir_ncm':
                        if (!$material) { $saida = ['erro' => 'Sem rascunho']; break; }
                        $material = $this->recalcularComProgresso($material, $ferramentas);
                        $saida = $this->estadoParaModelo($material);
                        break;
                    case 'oferecer_opcoes':
                        $opcoes = array_values(array_slice(array_map('strval', (array)($entrada['opcoes'] ?? [])), 0, 10));
                        $saida = ['ok' => true];
                        break;
                    case 'enviar_aprovacao':
                        if (!$material) { $saida = ['erro' => 'Sem rascunho']; break; }
                        $faltam = $this->catalogo->faltantes($this->catalogo->classe((int)$material['classe_id']), $material);
                        if ($faltam) { $saida = ['erro' => 'Faltam obrigatórios: ' . implode(', ', array_column($faltam, 'nome'))]; break; }
                        $material = $this->enviarAprovacao($material, $usuario, $ferramentas);
                        $this->atualizarCard($material);
                        $saida = ['ok' => true, 'requisicao' => $material['id']];
                        break;
                    default:
                        $saida = ['erro' => 'Ferramenta desconhecida'];
                }
                $resultados[] = ['type' => 'tool_result', 'tool_use_id' => $bloco['id'], 'content' => json_encode($saida, JSON_UNESCAPED_UNICODE)];
            }
            if (($r['stop_reason'] ?? '') !== 'tool_use' || !$resultados) break;
            $mensagens[] = ['role' => 'user', 'content' => $resultados];
            $textoFinal = ''; // só vale o texto da última volta
        }

        if (trim($textoFinal) === '') $textoFinal = 'Pronto, atualizei o rascunho.';
        return [['texto' => $textoFinal, 'opcoes' => $opcoes], $material, $conversa];
    }

    private function estadoParaModelo(array $m): array
    {
        return [
            'id' => $m['id'], 'classe' => $m['classe_nome'], 'status' => $m['status'],
            'atributos' => array_map(fn($a) => $a['valor'] . ($a['origem'] === 'ia' && !$a['revisado'] ? ' (sugerido pela IA)' : ''), $m['atributos'] ?: []),
            'faltando_obrigatorios' => $m['faltantes'] ?? [],
            'descricao_curta' => $m['descricao_curta'],
            'duplicados' => $m['duplicados'] ?? [],
            'ncm' => $m['ncm'] ? array_intersect_key($m['ncm'], array_flip(['ncm', 'descricao', 'confianca', 'selo', 'justificativa', 'faltando'])) : null,
        ];
    }

    /**
     * Uma volta do modelo. Os dois motores usam o mesmo formato (Messages API da Anthropic):
     * entra {system, messages, tools}, sai {content: [...], stop_reason}.
     * No modo remoto, o serviço na VPS recebe isso em POST {HERMES_API_URL}/v1/turno.
     */
    private function chamarModelo(string $system, array $mensagens, array $tools, array $conversa, array $usuario): array
    {
        $corpo = [
            'model' => env('HERMES_MODEL', 'claude-sonnet-5-5'),
            'max_tokens' => 1024,
            'system' => $system,
            'tools' => $tools,
            'messages' => $mensagens,
        ];
        if ($this->motor() === 'remoto') {
            $url = rtrim(env('HERMES_API_URL'), '/') . '/v1/turno';
            $headers = ['content-type: application/json', 'authorization: Bearer ' . env('HERMES_API_TOKEN', ''), 'x-client-app: CatalogoVB'];
            $corpo['contexto'] = ['tenant' => 'vilaboa', 'conversa_id' => $conversa['id'], 'usuario' => ['id' => $usuario['id'], 'nome' => $usuario['nome'], 'perfil' => $usuario['perfil']]];
        } else {
            $url = 'https://api.anthropic.com/v1/messages';
            $headers = ['content-type: application/json', 'x-api-key: ' . env('ANTHROPIC_API_KEY'), 'anthropic-version: 2023-06-01'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => (int)env('HERMES_TIMEOUT', 90),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($corpo, JSON_UNESCAPED_UNICODE),
        ]);
        $resposta = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        curl_close($ch);
        if ($resposta === false) throw new \RuntimeException($erro);
        $json = json_decode($resposta, true);
        if ($status >= 400 || !isset($json['content'])) {
            throw new \RuntimeException('HTTP ' . $status . ' ' . ($json['error']['message'] ?? ''));
        }
        return $json;
    }

    // ------------------------------------------------------------------ streaming do texto

    private function transmitir(string $texto): void
    {
        $pedacos = preg_split('/(\s+)/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE);
        $buffer = '';
        $n = 0;
        foreach ($pedacos as $p) {
            $buffer .= $p;
            if (++$n % 6 === 0) {
                ($this->emit)('delta', ['texto' => $buffer]);
                $buffer = '';
                usleep(35000);
            }
        }
        if ($buffer !== '') ($this->emit)('delta', ['texto' => $buffer]);
    }
}
