# Hermes — arquitetura

## Princípio: o dado manda, a IA sugere

O Hermes nunca grava nada por texto. Ele chama ferramentas; cada ferramenta valida contra o dicionário e grava no banco. O card do material é desenhado a partir do registro gravado e chega ao front pelo evento `rascunho`.

```
Usuário ──► POST /api/hermes/chat (SSE)
               │
               ▼
        HermesService::conversar
               │  motor = mock | anthropic
               ▼
   ┌──────────── ferramentas ─────────────┐
   │ identificar_classe / listar_classes  │  CatalogoService::identificarClasse
   │ criar_rascunho                       │  CatalogoService::novoRascunho
   │ preencher_atributos                  │  validarValores → aplicarAtributos (origem usuario|ia)
   │ gerar_descricao                      │  CatalogoService::gerarDescricao (padrão RM, 40 car.)
   │ buscar_similares                     │  CatalogoService::buscarSimilares (≥ 75% dos atributos iguais)
   │ sugerir_ncm                          │  NcmService::sugerir (só tabela vigente)
   │ oferecer_opcoes                      │  botões abaixo da pergunta
   │ enviar_aprovacao                     │  só a pedido do usuário e sem obrigatório faltando
   └──────────────────────────────────────┘
               │
               ▼
   eventos SSE: conversa · tool · delta · opcoes · rascunho · fim · erro
```

## Origem dos atributos

| origem | quando | no card |
|---|---|---|
| `usuario` | o usuário disse no chat | normal |
| `ia` | o Hermes deduziu (ex.: `sugestao_ia` da classe) | `accent-soft` + "· IA" até alguém confirmar |
| `manual` | editado no card | normal |

Confirmar no card (`PUT /api/materiais/{id}/atributos` com `confirmar`) marca `revisado = true`.

## NCM

`NcmService::sugerir` aplica as regras da classe (`ncm_regras` em `classes.json`), valida na tabela `ncm_vigente.json`, compara com o histórico da família no RM e calcula o selo:

| selo | regra |
|---|---|
| `automatico` | confiança ≥ 0,90, código vigente e sem divergência com o histórico |
| `revisar` | confiança 0,70–0,89, ou diverge do histórico, ou depende de atributo sugerido pela IA |
| `revisao_obrigatoria` | confiança < 0,70, sem código ou código fora da tabela |
| `manual` | decidido por uma pessoa (`POST /api/materiais/{id}/ncm/decidir`) |
| `extinto` | código saiu de vigência; bloqueia o envio ao RM |

Toda decisão grava `ncm_sugerido`, `ncm_final`, usuário e data em `ncm.decisao`.

## Estados da requisição

```
rascunho ──enviar──► em_aprovacao ──aprovar──► aprovada ──(NCM liberado)──► enviado_rm
   ▲                     │  │                     │                           
   └──── devolvida ◄─────┘  └──► descartada       └──(falha RM/uMov)──► erro_integracao ──reenviar──►
```

## Motor Claude

`HERMES_PROVIDER=anthropic` usa a Messages API com *tool use*. O system prompt leva as regras de tom (primeira pessoa, uma pergunta por vez), a lista de classes e o estado atual do rascunho. Até 8 voltas de ferramenta por mensagem. Em falha, o turno é refeito no motor local e o chat mostra o aviso.

## Endpoints

| Método | Rota | |
|---|---|---|
| GET | `/api/tenant/theme` | tema whitelabel |
| POST | `/api/login` | e-mail + senha → token |
| GET | `/api/me`, `/api/status`, `/api/resumo` | sessão, motores, painel |
| GET | `/api/classes` | dicionário |
| POST | `/api/hermes/chat` | conversa (SSE) |
| GET | `/api/conversas`, `/api/conversas/{id}` | histórico do chat |
| GET | `/api/materiais?status=&q=&meus=1` | lista |
| GET | `/api/materiais/{id}` | detalhe (+ `bloqueio_rm`) |
| PUT | `/api/materiais/{id}/atributos` | editar / confirmar sugestões |
| POST | `/api/materiais/{id}/enviar` · `aprovar` · `devolver` · `descartar` · `enviar-rm` | fluxo |
| GET/POST | `/api/materiais/{id}/ncm` · `ncm/sugerir` · `ncm/decidir` | NCM |
| GET | `/api/ncm?q=` | autocomplete (só vigente) |
| GET | `/api/integracao`, `/api/usuarios` | admin |
