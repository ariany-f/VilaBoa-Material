<?php
/**
 * Catálogo VB — API REST + SPA.
 * Mesmo padrão do Portal do Funcionário VB: PHP puro, dados em JSON, front Vue compilado em backend/public.
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// --------------------------------------------------------------- arquivos estáticos / SPA
$apiPos = strpos($requestUri, '/api/');
if ($apiPos === false) {
    $subPath = preg_replace('#^.*/(assets|img)/#', '/$1/', $requestUri);
    $filePath = realpath(__DIR__ . $subPath);
    if ($requestUri !== '/' && $filePath && str_starts_with($filePath, realpath(__DIR__)) && is_file($filePath)) {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mimes = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'webp' => 'image/webp', 'woff2' => 'font/woff2'];
        if (isset($mimes[$ext])) header('Content-Type: ' . $mimes[$ext]);
        readfile($filePath);
        exit;
    }
    $spa = __DIR__ . '/index.html';
    header('Content-Type: text/html; charset=utf-8');
    if (is_file($spa)) readfile($spa);
    else echo '<p style="font-family:sans-serif">Front ainda não compilado. Rode <code>npm run build</code> em <code>frontend/</code> ou use <code>iniciar-dev.bat</code>.</p>';
    exit;
}

$rota = '/' . trim(substr($requestUri, $apiPos + 4), '/'); // tudo depois de /api
$metodo = $_SERVER['REQUEST_METHOD'];

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../database/Banco.php';
require_once __DIR__ . '/../services/CatalogoService.php';
require_once __DIR__ . '/../services/NcmService.php';
require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/IntegracaoService.php';
require_once __DIR__ . '/../services/HermesService.php';

use App\Database\Banco;
use App\Services\{AuthService, CatalogoService, NcmService, IntegracaoService, HermesService};

date_default_timezone_set('America/Sao_Paulo');
Banco::prepararDadosIniciais();

$auth = new AuthService();
$catalogo = new CatalogoService();
$ncm = new NcmService();
$integracao = new IntegracaoService();
$hermes = new HermesService($catalogo, $ncm);

// --------------------------------------------------------------- helpers
function responder($dados, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function erro(string $mensagem, int $status = 400): void { responder(['sucesso' => false, 'mensagem' => $mensagem], $status); }
function corpo(): array { return json_decode(file_get_contents('php://input') ?: '[]', true) ?: []; }

function usuarioLogado(AuthService $auth): array
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!$h && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) if (strtolower($k) === 'authorization') $h = $v;
    }
    $u = $auth->usuarioDoToken(preg_replace('/^Bearer\s+/i', '', $h));
    if (!$u) erro('Sessão expirada. Entre novamente.', 401);
    return $u;
}
function exigir(array $u, string $menu): void
{
    if (!AuthService::pode($u, $menu)) erro('Seu perfil não tem acesso a esta ação.', 403);
}
function carregarMaterial(CatalogoService $c, int $id): array
{
    $m = $c->material($id);
    if (!$m) erro('Material não encontrado.', 404);
    return $m;
}

/** Após aprovar (ou após o fiscal decidir o NCM), envia ao RM se o NCM permitir. */
function tentarEnvioRm(array $m, array $u, CatalogoService $c, IntegracaoService $i): array
{
    if ($m['status'] !== 'aprovada' && $m['status'] !== 'erro_integracao') return $m;
    if (NcmService::bloqueiaRm($m['ncm'])) return $m;
    $m = $i->enviar($m, $u);
    $m = $m['status'] === 'enviado_rm'
        ? $c->registrar($m, 'Integração', 'Enviado ao RM', 'Código ' . $m['codigo_erp'])
        : $c->registrar($m, 'Integração', 'Erro na integração', $m['erro_integracao']['mensagem'] ?? null);
    return $c->salvar($m);
}

set_exception_handler(function (\Throwable $e) {
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode(['sucesso' => false, 'mensagem' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
});

// --------------------------------------------------------------- rotas públicas
if ($rota === '/tenant/theme' && $metodo === 'GET') responder(Banco::ler('tenant'));

if ($rota === '/demo/usuarios' && $metodo === 'GET') {
    if (!$auth->demoAtivo()) responder([]);
    responder(['senha' => AuthService::SENHA_DEMO, 'usuarios' => $auth->usuarios()]);
}

if ($rota === '/login' && $metodo === 'POST') {
    $b = corpo();
    $r = $auth->entrar($b['email'] ?? '', $b['senha'] ?? '');
    if (!$r) erro('E-mail ou senha inválidos.', 401);
    responder(['sucesso' => true] + $r);
}

// --------------------------------------------------------------- rotas autenticadas
$u = usuarioLogado($auth);

if ($rota === '/me') responder(['usuario' => $u]);

if ($rota === '/status') responder([
    'hermes' => $hermes->motor(),
    'modelo' => match ($hermes->motor()) { 'anthropic' => env('HERMES_MODEL', 'claude-sonnet-5-5'), 'remoto' => parse_url(env('HERMES_API_URL'), PHP_URL_HOST), default => 'regras-v1' },
    'integracoes' => $integracao->modo(),
    'versao_tabela_ncm' => $ncm->tabela()['versao_tabela'] ?? null,
]);

if ($rota === '/resumo') responder($catalogo->resumo($u));

if ($rota === '/classes') responder($catalogo->classes());

if ($rota === '/ncm' && $metodo === 'GET') responder($ncm->pesquisar($_GET['q'] ?? ''));

// ---- Hermes (SSE)
if ($rota === '/hermes/chat' && $metodo === 'POST') {
    exigir($u, 'chat');
    $b = corpo();
    $texto = trim($b['texto'] ?? '');
    if ($texto === '') erro('Escreva uma mensagem.');

    @ini_set('zlib.output_compression', '0');
    @ini_set('output_buffering', '0');
    @set_time_limit(180);
    while (ob_get_level() > 0) ob_end_flush();
    ob_implicit_flush(true);
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-transform');
    header('X-Accel-Buffering: no');
    header('Connection: keep-alive');
    echo ':' . str_repeat(' ', 2048) . "\n\n"; // força o primeiro flush em proxies

    $emit = function (string $evento, array $dados) {
        echo "event: $evento\n";
        echo 'data: ' . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
        @flush();
    };
    try {
        $hermes->conversar($u, isset($b['conversa_id']) ? (int)$b['conversa_id'] : null, $texto, $emit);
    } catch (\Throwable $e) {
        $emit('erro', ['mensagem' => 'Tive um problema ao processar: ' . $e->getMessage()]);
        $emit('fim', []);
    }
    exit;
}

if ($rota === '/conversas') responder($hermes->conversas($u));
if (preg_match('#^/conversas/(\d+)$#', $rota, $m)) {
    $c = $hermes->conversa((int)$m[1], $u);
    if (!$c) erro('Conversa não encontrada.', 404);
    responder($c);
}

// ---- Materiais / requisições
if ($rota === '/materiais' && $metodo === 'GET') {
    $filtro = ['status' => isset($_GET['status']) && $_GET['status'] !== '' ? explode(',', $_GET['status']) : null, 'q' => $_GET['q'] ?? null];
    if (!empty($_GET['meus'])) $filtro['solicitante_id'] = $u['id'];
    responder($catalogo->materiais($filtro));
}

if (preg_match('#^/materiais/(\d+)(?:/(.+))?$#', $rota, $mm)) {
    $id = (int)$mm[1];
    $acao = $mm[2] ?? '';
    $mat = carregarMaterial($catalogo, $id);
    $b = $metodo === 'GET' ? [] : corpo();
    $classe = $catalogo->classe((int)$mat['classe_id']);

    switch ("$metodo $acao") {
        case 'GET ':
            $mat['classe'] = $classe;
            $mat['bloqueio_rm'] = NcmService::bloqueiaRm($mat['ncm']);
            responder($mat);

        case 'PUT atributos':
            if (!in_array($mat['status'], ['rascunho', 'devolvida', 'em_aprovacao'], true)) erro('Este material não pode mais ser editado.');
            if ($mat['status'] === 'em_aprovacao' && !AuthService::pode($u, 'aprovacao')) erro('Em aprovação: só o aprovador pode editar.', 403);
            $valores = (array)($b['valores'] ?? []);
            $mat = $catalogo->aplicarAtributos($mat, $valores, 'manual');
            foreach ((array)($b['confirmar'] ?? []) as $k) {
                if (isset($mat['atributos'][$k])) $mat['atributos'][$k]['revisado'] = true;
            }
            $mat = $catalogo->registrar($mat, $u['nome'], 'Atributos editados no card', implode(', ', array_map(fn($k, $v) => "$k=$v", array_keys($valores), $valores)) ?: 'confirmou sugestões da IA');
            $mat = $catalogo->salvar($catalogo->recalcular($mat, $ncm));
            responder($mat);

        case 'POST enviar':
            if (!in_array($mat['status'], ['rascunho', 'devolvida'], true)) erro('Só rascunhos e devolvidas podem ir para aprovação.');
            if ($f = $catalogo->faltantes($classe, $mat)) erro('Falta preencher: ' . implode(', ', array_column($f, 'nome')) . '.');
            $mat['status'] = 'em_aprovacao';
            $mat['enviado_aprovacao_em'] = CatalogoService::agora();
            $mat = $catalogo->salvar($catalogo->registrar($mat, $u['nome'], 'Enviado para aprovação'));
            responder($mat);

        case 'POST aprovar':
            exigir($u, 'aprovacao');
            if ($mat['status'] !== 'em_aprovacao') erro('Só requisições em aprovação podem ser aprovadas.');
            $mat['status'] = 'aprovada';
            $mat['aprovado_por'] = $u['nome'];
            $mat = $catalogo->salvar($catalogo->registrar($mat, $u['nome'], 'Aprovada'));
            responder(tentarEnvioRm($mat, $u, $catalogo, $integracao));

        case 'POST devolver':
            exigir($u, 'aprovacao');
            if ($mat['status'] !== 'em_aprovacao') erro('Só requisições em aprovação podem ser devolvidas.');
            $motivo = trim($b['motivo'] ?? '');
            if ($motivo === '') erro('Diga o que precisa ser ajustado.');
            $mat['status'] = 'devolvida';
            $mat['motivo_devolucao'] = $motivo;
            responder($catalogo->salvar($catalogo->registrar($mat, $u['nome'], 'Devolvida', $motivo)));

        case 'POST descartar':
            $dono = (int)$mat['solicitante']['id'] === (int)$u['id'];
            if (!AuthService::pode($u, 'chat') && !AuthService::pode($u, 'aprovacao')) erro('Perfil de consulta não altera requisições.', 403);
            if (!$dono && !AuthService::pode($u, 'aprovacao')) erro('Sem permissão para descartar.', 403);
            if (in_array($mat['status'], ['enviado_rm', 'descartada'], true)) erro('Este material não pode ser descartado.');
            $mat['status'] = 'descartada';
            responder($catalogo->salvar($catalogo->registrar($mat, $u['nome'], 'Descartada', trim($b['motivo'] ?? '') ?: null)));

        case 'POST enviar-rm':
            exigir($u, 'aprovacao');
            if (!in_array($mat['status'], ['aprovada', 'erro_integracao'], true)) erro('Só materiais aprovados vão ao RM.');
            if ($motivo = NcmService::bloqueiaRm($mat['ncm'])) erro($motivo);
            responder(tentarEnvioRm($mat, $u, $catalogo, $integracao));

        case 'GET ncm':
            responder($mat['ncm']);

        case 'POST ncm/sugerir':
            $mat['ncm'] = $ncm->sugerir($classe, $mat, $catalogo);
            responder($catalogo->salvar($catalogo->registrar($mat, $u['nome'], 'NCM recalculado')));

        case 'POST ncm/decidir':
            exigir($u, 'aprovacao');
            try {
                $mat['ncm'] = $ncm->decidir($mat['ncm'] ?? [], $b['acao'] ?? 'aceitar', $b['ncm'] ?? null, $u);
            } catch (\InvalidArgumentException $e) { erro($e->getMessage()); }
            $mat = $catalogo->salvar($catalogo->registrar($mat, $u['nome'], 'NCM definido', $mat['ncm']['ncm']));
            responder(tentarEnvioRm($mat, $u, $catalogo, $integracao));
    }
    erro('Rota não encontrada.', 404);
}

// ---- Integração e administração
if ($rota === '/integracao') { exigir($u, 'integracao'); responder(['modo' => $integracao->modo(), 'log' => $integracao->log()]); }
if ($rota === '/usuarios') { exigir($u, 'administracao'); responder($auth->usuarios()); }

erro('Rota não encontrada.', 404);
