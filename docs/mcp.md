# AcidTalk 2.0 — Server MCP

AcidTalk espone un server [Model Context Protocol](https://modelcontextprotocol.io) con trasporto **Streamable HTTP** su `POST /api/mcp` (JSON-RPC 2.0, protocollo `2025-06-18`). Permette a Claude.ai, Claude Desktop, Claude Code, Perplexity e altri client MCP di leggere i canali, cercare messaggi e pubblicare, con i permessi dell'utente proprietario del token.

## Autenticazione

Header `Authorization: Bearer <token personale>`. Il token si genera da **Profilo → API & MCP** oppure con `php artisan acidtalk:token email@azienda.it`.

## Configurazione client

**Claude Code / CLI**

```bash
claude mcp add --transport http acidtalk https://talk.acidsoft.it/api/mcp \
  --header "Authorization: Bearer <token>"
```

**Claude Desktop** (`claude_desktop_config.json`) tramite `mcp-remote`:

```json
{
  "mcpServers": {
    "acidtalk": {
      "command": "npx",
      "args": ["-y", "mcp-remote", "https://talk.acidsoft.it/api/mcp", "--header", "Authorization: Bearer <token>"]
    }
  }
}
```

**Claude.ai / Perplexity** (connettori MCP remoti): URL `https://talk.acidsoft.it/api/mcp`, header `Authorization: Bearer <token>`.

## Tool

| Tool | Parametri | Descrizione |
|---|---|---|
| `list_channels` | `include_archived?` | canali visibili (pubblici, privati di cui si è membri, DM) con id, tipo, argomento; con `include_archived: true` anche gli archiviati, leggibili con `read_channel` ma non scrivibili |
| `read_channel` | `channel` (id o nome), `limit?` (default 50) | ultimi messaggi con autore, data, allegati, numero risposte |
| `read_thread` | `message_id` | messaggio radice e risposte |
| `search_messages` | `query`, `channel?`, `limit?` | ricerca testuale |
| `post_message` | `channel`, `body`, `parent_id?` | pubblica un messaggio Markdown (anche come risposta in thread) |
| `list_users` | — | utenti dell'organizzazione con ruolo e stato online |

## Risorse e prompt

- Risorse `acidtalk://channel/{id}` (`resources/list`, `resources/read`) → testo degli ultimi messaggi del canale.
- Prompt `summarize_channel` (`prompts/get` con argomento `channel`) → istruzione pronta per riassumere un canale.

## Esempio

```bash
curl -s https://talk.acidsoft.it/api/mcp \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"read_channel","arguments":{"channel":"generale","limit":20}}}'
```

`GET /api/mcp` restituisce una scheda informativa (nome, versione, tool) utile per verificare la raggiungibilità.

## Sicurezza

- Ogni token è legato a un utente: il server MCP non può leggere canali privati di cui l'utente non è membro.
- Gli ospiti vedono solo i canali a cui sono stati aggiunti.
- Revoca i token da Profilo → API & MCP; le richieste sono soggette al rate limit `api`.

## Risoluzione problemi

Prova rapida (sostituisci URL e token):

```bash
curl -i https://chat.example.com/api/mcp \
  -H 'Authorization: Bearer <token>' -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"curl","version":"1"}}}'
```

| Risposta | Significato |
|---|---|
| `200` con `result.serverInfo.name = "acidtalk"` | server MCP e token funzionano |
| `401` con `WWW-Authenticate: Bearer` | token mancante, revocato o scritto male (deve iniziare con `<id>|`) |
| `419 CSRF token mismatch` | backend precedente alla 2.6.1 chiamato con un'intestazione `Origin` del dominio stesso (ispettori MCP nel browser): aggiorna `bootstrap/app.php` |
| `202` con intestazione `sg-captcha: challenge` e HTML che rimanda a `/.well-known/sgcaptcha/` | **Anti-Bot AI di SiteGround**: la richiesta non arriva a Laravel |

### SiteGround e Anti-Bot AI

SiteGround filtra tutte le richieste prima del sito e presenta una verifica JavaScript (captcha) agli indirizzi che sembrano automatizzati, in particolare quelli dei data center (AWS, Google Cloud…) da cui partono Claude.ai, Perplexity e gli altri client MCP remoti. Un browser la supera da solo, un client MCP no: per questo il connettore "non risponde" anche se dal proprio PC `GET /api/mcp` funziona.

Non esiste un'impostazione in Site Tools: va aperto un ticket al supporto SiteGround chiedendo di **escludere il percorso `/api/` (o l'intero sottodominio) dall'Anti-Bot AI / SG-Captcha**. Le API sono comunque protette dal token Bearer e dal limite di richieste di Laravel.

Testo di esempio per il ticket:

> Il vostro Anti-Bot AI risponde con HTTP 202 e `sg-captcha: challenge` alle richieste verso `https://<dominio>/api/` (API REST e server MCP usati da app mobile e da servizi AI come Claude e Perplexity, che non possono eseguire il captcha). Vi chiedo di escludere dall'Anti-Bot AI / SG-Captcha il percorso `/api/` del dominio `<dominio>` (in alternativa l'intero sottodominio). Le richieste sono autenticate con token Bearer.
