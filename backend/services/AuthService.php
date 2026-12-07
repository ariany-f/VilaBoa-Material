<?php
namespace App\Services;

use App\Database\Banco;

/**
 * Login e sessão por token assinado (HMAC-SHA256), no mesmo espírito do Portal do Funcionário.
 * Perfis: consulta, cadastro (cadastro de material) e aprovacao.
 */
class AuthService
{
    public const SENHA_DEMO = 'VilaBoa@2026';

    public const MENUS = [
        'consulta'  => ['inicio', 'itens', 'requisicoes', 'dicionario'],
        'cadastro'  => ['inicio', 'chat', 'itens', 'requisicoes', 'dicionario'],
        'aprovacao' => ['inicio', 'chat', 'itens', 'requisicoes', 'aprovacao', 'dicionario', 'integracao', 'administracao'],
    ];

    private function segredo(): string
    {
        return env('APP_SEGREDO', 'catalogo-vb-dev-segredo');
    }

    public function demoAtivo(): bool
    {
        return filter_var(env('DEMO_ATIVO', 'true'), FILTER_VALIDATE_BOOLEAN);
    }

    public function usuarios(): array
    {
        return array_map(fn($u) => $this->publico($u), Banco::ler('usuarios'));
    }

    public function entrar(string $email, string $senha): ?array
    {
        foreach (Banco::ler('usuarios') as $u) {
            if (!$u['ativo'] || mb_strtolower($u['email']) !== mb_strtolower(trim($email))) continue;
            $ok = false;
            if (!empty($u['senha_hash'])) $ok = password_verify($senha, $u['senha_hash']);
            elseif (!empty($u['senha_demo']) && $this->demoAtivo()) $ok = hash_equals(self::SENHA_DEMO, $senha);
            if ($ok) return ['usuario' => $this->publico($u), 'token' => $this->gerarToken($u)];
        }
        return null;
    }

    public function gerarToken(array $u, int $validade = 43200): string
    {
        $payload = base64_encode(json_encode(['uid' => $u['id'], 'exp' => time() + $validade]));
        return $payload . '.' . hash_hmac('sha256', $payload, $this->segredo());
    }

    public function usuarioDoToken(?string $token): ?array
    {
        if (!$token || !str_contains($token, '.')) return null;
        [$payload, $assinatura] = explode('.', $token, 2);
        if (!hash_equals(hash_hmac('sha256', $payload, $this->segredo()), $assinatura)) return null;
        $dados = json_decode(base64_decode($payload), true);
        if (!$dados || $dados['exp'] < time()) return null;
        foreach (Banco::ler('usuarios') as $u) if ((int)$u['id'] === (int)$dados['uid'] && $u['ativo']) return $this->publico($u);
        return null;
    }

    public function publico(array $u): array
    {
        unset($u['senha_hash'], $u['senha_demo']);
        $u['menus'] = self::MENUS[$u['perfil']] ?? self::MENUS['consulta'];
        return $u;
    }

    public static function pode(array $usuario, string $menu): bool
    {
        return in_array($menu, self::MENUS[$usuario['perfil']] ?? [], true);
    }
}
