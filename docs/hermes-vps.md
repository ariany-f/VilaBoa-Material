# Hermes na VPS — contrato com o Catálogo VB

O Catálogo VB não precisa saber qual modelo roda na VPS. Ele manda uma **volta de conversa** e recebe a resposta no formato da *Messages API* da Anthropic (texto e/ou chamadas de ferramenta). **As ferramentas rodam no Catálogo**, porque são elas que gravam no banco, validam contra o dicionário e geram descrição, duplicados e NCM. A VPS só decide o que dizer e qual ferramenta chamar.

## Configuração no Catálogo (`backend/config/.env`)

```ini
HERMES_PROVIDER=remoto
HERMES_API_URL=https://hermes.suavps.com.br
HERMES_API_TOKEN=token-compartilhado
HERMES_TIMEOUT=90
HERMES_MODEL=claude-sonnet-5-5   # repassado em "model"; a VPS pode ignorar
```

Se a VPS não responder, der erro HTTP ou passar do timeout, o Catálogo refaz o turno no motor local e mostra no chat: *"O serviço do Hermes (VPS) não respondeu (...). Segui com o modo local."*

## Endpoint que a VPS precisa expor

`POST {HERMES_API_URL}/v1/turno`

Cabeçalhos enviados: `Authorization: Bearer {HERMES_API_TOKEN}`, `Content-Type: application/json`, `X-Client-App: CatalogoVB`.

### Corpo recebido

```json
{
  "model": "claude-sonnet-5-5",
  "max_tokens": 1024,
  "system": "Você é o Hermes... (regras de tom, classes disponíveis e o estado atual do rascunho)",
  "tools": [ { "name": "preencher_atributos", "description": "...", "input_schema": { ... } } ],
  "messages": [
    { "role": "user", "content": "preciso de colete refletivo GG verde neon" },
    { "role": "assistant", "content": [ { "type": "tool_use", "id": "toolu_1", "name": "criar_rascunho", "input": { "classe_id": 1 } } ] },
    { "role": "user", "content": [ { "type": "tool_result", "tool_use_id": "toolu_1", "content": "{...estado do rascunho...}" } ] }
  ],
  "contexto": {
    "tenant": "vilaboa",
    "conversa_id": 12,
    "usuario": { "id": 1, "nome": "Nadjane Souza", "perfil": "cadastro" }
  }
}
```

### Resposta esperada

Mesmo formato da Messages API:

```json
{
  "content": [
    { "type": "text", "text": "Anotei tamanho GG e cor verde neon." },
    { "type": "tool_use", "id": "toolu_2", "name": "preencher_atributos", "input": { "valores": { "tamanho": "GG", "cor": "Verde neon" }, "origem": "usuario" } }
  ],
  "stop_reason": "tool_use"
}
```

- `stop_reason: "tool_use"` → o Catálogo executa as ferramentas, devolve os `tool_result` e chama `/v1/turno` de novo (até 8 voltas por mensagem).
- `stop_reason: "end_turn"` → o texto da última volta vai para o chat (em streaming para o usuário).
- Erro → qualquer HTTP ≥ 400; uma mensagem em `{"error":{"message":"..."}}` aparece no aviso do chat.

Se a VPS for só um proxy para o Claude, ela pode repassar `model`, `max_tokens`, `system`, `tools` e `messages` direto para `https://api.anthropic.com/v1/messages` (retirando `contexto`) e devolver a resposta como veio. Assim a chave da Anthropic fica só na VPS.

## Ferramentas (executadas no Catálogo)

| Ferramenta | Entrada | O que faz |
|---|---|---|
| `listar_classes` | — | Classes, atributos, obrigatórios e opções válidas |
| `criar_rascunho` | `classe_id` | Cria o rascunho da conversa |
| `preencher_atributos` | `valores` (chave → valor), `origem` (`usuario` \| `ia`) | Valida contra o dicionário, grava, recalcula descrição, duplicados e NCM |
| `buscar_similares` | — | Recalcula e devolve duplicados |
| `sugerir_ncm` | — | Recalcula e devolve o NCM com selo e confiança |
| `oferecer_opcoes` | `opcoes` (lista) | Botões de resposta abaixo da pergunta |
| `enviar_aprovacao` | — | Só quando o usuário pede e não há obrigatório faltando |

Regras que o modelo precisa seguir (já vão no `system`): português do Brasil, primeira pessoa, uma pergunta por vez, nunca inventar descrição, só valores das opções, o que foi deduzido vai com `origem: "ia"`.

## Teste rápido da VPS

```bash
curl -X POST https://hermes.suavps.com.br/v1/turno \
  -H "Authorization: Bearer token-compartilhado" -H "Content-Type: application/json" \
  -d '{"model":"claude-sonnet-5-5","max_tokens":200,"system":"Responda curto.","tools":[],"messages":[{"role":"user","content":"oi"}]}'
```

Deve voltar `{"content":[{"type":"text","text":"..."}],"stop_reason":"end_turn"}`.
