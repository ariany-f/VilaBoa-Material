# Catálogo VB — Cadastro de materiais com o Hermes (IA)

Portal no mesmo padrão do **Portal do Funcionário VB** (PHP puro + Vue 3 + Vite + Tailwind, dados em JSON) para o cadastro de materiais da **Vila Boa Construções e Serviços**.

O usuário conversa com o **Hermes**, o material é montado ao vivo num card ao lado do chat, passa por aprovação e segue para o **TOTVS RM** e o **uMov**. Visual e regras seguem o design system *Catálogo VB* compartilhado no Claude (tokens, componentes MaterialCard, ChatMessage, NcmField, StatusBadge e o guia de whitelabel).

---

## 🎯 Fluxo

1. **Chat com o Hermes** — o solicitante descreve o material ("preciso de colete refletivo GG verde neon").
2. O Hermes **identifica a classe** no dicionário, **preenche os atributos** e pergunta **uma coisa por vez** o que falta ("Qual classe de refletividade: 2 ou 3?"), com botões de resposta.
3. O **card do material** (painel à direita) mostra o que está gravado no banco, nunca o texto do chat:
   - campo sugerido pela IA e ainda não revisado em **violeta** (`accent-soft`) com "· IA" — um clique confirma ou troca;
   - obrigatório faltando com **borda tracejada vermelha**;
   - **descrição curta e longa** no padrão RM (MAIÚSCULAS, sem acento, até 40 caracteres) geradas pelo **servidor**;
   - **aviso de duplicado** com o código ERP e a diferença;
   - **NCM** com selo de origem e confiança.
4. **Enviar para aprovação** → o aprovador **aprova, devolve (com motivo) ou descarta**.
5. **NCM**: só vai ao RM com selo *NCM automático* ou *Manual*. *Sugerido · revisar*, *Revisão obrigatória* e *NCM extinto* esperam alguém do perfil **Aprovação** (Aceitar · Escolher alternativa · Buscar outro NCM).
6. Aprovado e NCM liberado → **envio automático ao TOTVS RM** (gera o código ERP) e **sincronização no uMov**. Erros ficam em *Aprovação › Erros de integração* com **Reenviar ao RM**.

## 🧭 Telas

### Perfis

| Perfil | Pode |
|---|---|
| **Consulta** | Ver Início, Itens, Requisições e Dicionário. Não cria nem altera nada. |
| **Cadastro de Material** | Tudo da Consulta + Chat com o Hermes, editar e enviar os próprios rascunhos, corrigir devolvidas. |
| **Aprovação** | Tudo do Cadastro + aprovar/devolver/descartar, decidir o NCM, enviar/reenviar ao RM, Integração e Administração. |

| Menu | Consulta | Cadastro | Aprovação |
|---|:-:|:-:|:-:|
| Início, Itens, Requisições, Dicionário | ✓ | ✓ | ✓ |
| Chat com Hermes |  | ✓ | ✓ |
| Aprovação, Integração, Administração |  |  | ✓ |

### Acessos de demonstração (senha `VilaBoa@2026`)

| Nome | E-mail | Perfil |
|---|---|---|
| Nadjane Souza | nadjane@vilaboa.com.br | Cadastro de Material |
| Ricardo Almeida | ricardo@vilaboa.com.br | Aprovação |
| Fernanda Lima | fernanda@vilaboa.com.br | Aprovação (fiscal) |
| Paulo Mendes | paulo@vilaboa.com.br | Consulta |

Desligue com `DEMO_ATIVO=false` no `.env` depois de cadastrar senhas reais (`senha_hash` em `backend/data/usuarios.json`, gerado com `password_hash`).

---

## 🤖 Hermes: três motores

Configure em `backend/config/.env` (copie de `.env.example`):

| `HERMES_PROVIDER` | Como funciona |
|---|---|
| `mock` (padrão) | Motor local por regras: identifica a classe por palavras-chave, extrai valores das opções do dicionário, sugere padrões e pergunta o que falta. Funciona sem internet e sem chave. |
| `remoto` | **Serviço do Hermes na VPS** (`HERMES_API_URL`, `HERMES_API_TOKEN`). O Catálogo manda cada volta da conversa e executa as ferramentas localmente. Contrato completo em [`docs/hermes-vps.md`](docs/hermes-vps.md). |
| `anthropic` | **Claude** via API da Anthropic (`ANTHROPIC_API_KEY`, `HERMES_MODEL`). Usa *tool use* com as mesmas ferramentas do motor local: `listar_classes`, `criar_rascunho`, `preencher_atributos`, `buscar_similares`, `sugerir_ncm`, `oferecer_opcoes`, `enviar_aprovacao`. Se a API falhar, cai no motor local e avisa no chat. |

O chat usa **SSE** (`POST /api/hermes/chat`, resposta `text/event-stream`) com os eventos `conversa`, `tool` (chips de progresso: "Buscando duplicados no RM…"), `delta` (texto em streaming), `opcoes`, `rascunho` (card atualizado; o campo que mudou pisca em violeta por 600 ms), `fim` e `erro`.

O Hermes **nunca escreve a descrição** nem escolhe NCM fora da tabela vigente: as ferramentas validam cada valor contra o dicionário e o servidor gera descrição, duplicados e NCM.

---

## 🚀 Como executar

### Opção 1: 1 clique
```bat
iniciar.bat
```
Servidor PHP embutido em `http://localhost:8010` (front já compilado em `backend/public`).

### Opção 2: desenvolvimento (hot reload)
```bat
iniciar-dev.bat
```
API PHP na porta `8010` e Vite na `5180` (proxy de `/api` para a API). Na primeira vez rode `npm install` dentro de `frontend/`.

Portas diferentes do Portal do Funcionário (8000/5173), então os dois rodam juntos.

### Publicar em subpasta (cPanel/Apache)
Copie a pasta inteira (sem `frontend/node_modules`). O `.htaccess` da raiz encaminha `/api` e as rotas da SPA para `backend/public/index.php` e bloqueia `backend/data`, `backend/services` e `frontend`.

---

## 🔌 Integrações

`backend/services/IntegracaoService.php`

| Variável | Uso |
|---|---|
| `TOTVS_RM_API_URL` / `TOTVS_RM_API_TOKEN` | Cadastro do produto no RM (`POST /api/estoque/produtos`). Vazio = simulado (gera código ERP sequencial). |
| `UMOV_API_URL` / `UMOV_API_TOKEN` | Sincronização do item no uMov. Vazio = simulado. |

O payload do RM já sai com `NOMEFANTASIA` (descrição curta), `DESCRICAO` (longa), `CODUNDCONTROLE` e `NUMNOCM`. Ajuste os nomes de campo à API REST do RM da Vila Boa.

---

## 🎨 Design system (Catálogo VB)

- Tokens em `frontend/src/tokens.css` (claro e escuro, `data-theme`), mapeados no `tailwind.config.js`. Nenhum componente usa hex direto.
- **Preto age, vinho identifica**: botão primário e segmento ativo em `action`; `brand` (vinho) no item ativo do menu, eyebrows e avatar. **Violeta (`accent`) é exclusivo do Hermes.**
- Plus Jakarta Sans na interface, IBM Plex Mono para descrição curta, código ERP e NCM.
- Badges sempre com ponto + texto. Foco visível de 2 px. Chat com `aria-live="polite"`.
- **Logo combinada Vila Boa + Mondego**: `marcas` em `tenant.json` (componente `LogoMarcas.vue`, usado no menu e no login). Para trocar o nome “MONDEGO” pelo logo, salve o arquivo em `backend/public/img/` e `frontend/public/img/` e preencha `light`/`dark` da Mondego.
- **Whitelabel**: `backend/data/tenant.json` (servido em `GET /api/tenant/theme`) troca só `brand-*`, logos, nome do produto e do assistente.

---

## 📂 Estrutura

```
Catalogo VB/
├── backend/
│   ├── config/            .env, env.php
│   ├── data/              JSON gravados (criados na 1ª execução a partir de data/exemplos)
│   │   └── exemplos/      classes, ncm_vigente, usuarios, tenant, materiais de demonstração
│   ├── database/          Banco.php (JSON) e create_tables.sql (MySQL, para migrar)
│   ├── services/
│   │   ├── HermesService.php      Assistente (mock + Claude), ferramentas e SSE
│   │   ├── CatalogoService.php    Dicionário, rascunhos, descrição padrão RM, duplicados
│   │   ├── NcmService.php         Sugestão, selo, confiança, justificativa e decisão fiscal
│   │   ├── IntegracaoService.php  TOTVS RM e uMov
│   │   └── AuthService.php        Login, token e perfis
│   └── public/            index.php (API + SPA), index.html e assets compilados
├── frontend/
│   └── src/
│       ├── App.vue
│       ├── tokens.css · style.css
│       ├── components/    Sidebar, Topbar, StatusBadge, ChatMessage, MaterialCard, NcmField, MaterialDetalhe…
│       ├── views/         Login, Início, Chat, Itens, Requisições, Aprovação, Dicionário, Integração, Administração
│       └── utils/         api (fetch + SSE), tema (whitelabel), dicionario, formato
├── docs/hermes-arquitetura.md
├── iniciar.bat · iniciar-dev.bat
└── README.md
```

Para voltar aos dados de demonstração, apague os `.json` de `backend/data` (os exemplos são copiados de novo na próxima requisição).
