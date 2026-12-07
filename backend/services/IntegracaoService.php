<?php
namespace App\Services;

use App\Database\Banco;

/**
 * Envio do material aprovado ao TOTVS RM (cadastro de produto) e ao uMov (sincronização de itens).
 * Sem URL configurada, funciona em modo simulado e gera o código ERP localmente.
 */
class IntegracaoService
{
    public function modo(): array
    {
        return [
            'rm' => env('TOTVS_RM_API_URL') ? 'real' : 'simulado',
            'umov' => env('UMOV_API_URL') ? 'real' : 'simulado',
        ];
    }

    public function log(): array
    {
        $log = Banco::ler('integracao_log');
        usort($log, fn($a, $b) => strcmp($b['quando'], $a['quando']));
        return $log;
    }

    /** Envia ao RM e, se der certo, ao uMov. Retorna o material atualizado. */
    public function enviar(array $material, array $usuario): array
    {
        $payload = [
            'CODIGOPRD' => null,
            'NOMEFANTASIA' => $material['descricao_curta'],
            'DESCRICAO' => $material['descricao_longa'],
            'CODUNDCONTROLE' => $material['unidade'],
            'NUMNOCM' => $material['ncm']['ncm'] ?? null,
            'CAMPOLIVRE' => 'Catálogo VB #' . $material['id'],
        ];

        $rm = $this->chamar('rm', env('TOTVS_RM_API_URL'), env('TOTVS_RM_API_TOKEN'), '/api/estoque/produtos', $payload);
        if (!$rm['ok']) {
            $this->registrarLog($material, 'rm', 'erro', $rm['mensagem'], $usuario);
            $material['status'] = 'erro_integracao';
            $material['erro_integracao'] = ['sistema' => 'TOTVS RM', 'mensagem' => $rm['mensagem'], 'quando' => CatalogoService::agora()];
            return $material;
        }
        $material['codigo_erp'] = $rm['codigo'];
        $this->registrarLog($material, 'rm', 'sucesso', 'Produto criado com código ' . $rm['codigo'], $usuario);

        $umov = $this->chamar('umov', env('UMOV_API_URL'), env('UMOV_API_TOKEN'), '/CenterWeb/api/item', [
            'alternativeIdentifier' => $rm['codigo'],
            'description' => $material['descricao_curta'],
        ]);
        if (!$umov['ok']) {
            $this->registrarLog($material, 'umov', 'erro', $umov['mensagem'], $usuario);
            $material['status'] = 'erro_integracao';
            $material['erro_integracao'] = ['sistema' => 'uMov', 'mensagem' => $umov['mensagem'], 'quando' => CatalogoService::agora()];
            return $material;
        }
        $this->registrarLog($material, 'umov', 'sucesso', 'Item sincronizado no uMov', $usuario);

        unset($material['erro_integracao']);
        $material['status'] = 'enviado_rm';
        $material['enviado_em'] = CatalogoService::agora();
        return $material;
    }

    private function chamar(string $sistema, ?string $url, ?string $token, string $rota, array $payload): array
    {
        if (!$url) {
            // Modo simulado
            if ($sistema === 'rm') {
                $codigo = Banco::alterar('sequencia_erp', function (&$s) {
                    $s['proximo'] = ($s['proximo'] ?? 102730) + 1;
                    return (string)$s['proximo'];
                });
                return ['ok' => true, 'codigo' => $codigo];
            }
            return ['ok' => true];
        }

        $ch = curl_init(rtrim($url, '/') . $rota);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
                'X-Client-App: CatalogoVB',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        $resposta = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        curl_close($ch);

        if ($resposta === false || $status >= 400) {
            return ['ok' => false, 'mensagem' => $erro ?: "HTTP $status: " . mb_substr((string)$resposta, 0, 200)];
        }
        $json = json_decode($resposta, true) ?: [];
        return ['ok' => true, 'codigo' => (string)($json['CODIGOPRD'] ?? $json['codigo'] ?? '')];
    }

    private function registrarLog(array $material, string $sistema, string $resultado, string $mensagem, array $usuario): void
    {
        Banco::alterar('integracao_log', function (&$log) use ($material, $sistema, $resultado, $mensagem, $usuario) {
            $log[] = [
                'id' => Banco::proximoId($log),
                'quando' => CatalogoService::agora(),
                'material_id' => $material['id'],
                'descricao_curta' => $material['descricao_curta'],
                'sistema' => $sistema === 'rm' ? 'TOTVS RM' : 'uMov',
                'resultado' => $resultado,
                'mensagem' => $mensagem,
                'usuario' => $usuario['nome'],
                'modo' => $this->modo()[$sistema],
            ];
        });
    }
}
