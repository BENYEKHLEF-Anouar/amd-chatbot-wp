# AMD Chatbot - Intelligent AI Assistant for WordPress

AMD Chatbot is an enterprise-grade WordPress plugin that integrates a customizable AI chatbot widget into any WordPress site. It supports multiple LLM providers (Anthropic Claude and Google Gemini), delivers real-time responses using Server-Sent Events (SSE) streaming, implements a local Retrieval-Augmented Generation (RAG) system with a custom database-driven knowledge base, and features sandboxed interactive artifact generation.

The plugin separates administrative management (backend configuration, crawler, file uploads, and knowledge base settings) from the visitor-facing chat widget (rendered via Shadow DOM for CSS isolation).

---

## Technical Architecture

The architecture is divided into two primary systems:

1.  **Administrative Backend (PHP/WordPress Core)**:
    *   Provides the settings page in the WordPress admin panel.
    *   Manages API keys, model selections, system prompts, and custom widget styling.
    *   Implements a custom database schema for sessions, messages, and knowledge.
    *   Runs the local RAG engine (content processing, crawling, keyword matching).
    *   Exposes secure REST API endpoints under the `/wp-json/amd-chatbot/v1/` namespace.
2.  **Public Frontend Widget (JavaScript/Shadow DOM)**:
    *   Injected dynamically onto frontend pages.
    *   Isolated using a Shadow Root to prevent style leaks or conflicts with the active WordPress theme.
    *   Maintains user sessions using `localStorage`.
    *   Communicates with the backend REST API via Server-Sent Events (SSE) for streaming tokens.
    *   Parses incoming markdown, code blocks, and Claude-style XML artifacts.
    *   Renders dynamic artifacts in a safe, sandboxed `iframe`.

---

## Directory Structure

```text
amd-chatbot-wp/
├── README.md                          # Repository documentation
└── amd-chatbot/                       # Plugin directory
    ├── amd-chatbot.php                # Plugin entrypoint, activation, constants, and database bootstrap
    ├── uninstall.php                  # Database tables and configuration cleanup
    └── includes/
        ├── class-amd-chatbot-admin.php  # Settings UI, crawler engine, and file upload validation
        └── class-amd-chatbot-public.php # REST API routing, SSE streaming, and widget enqueueing
```

---

## Custom Database Schema

To prevent bloating standard WordPress tables (`wp_posts` and `wp_postmeta`), the plugin registers three custom database tables on activation:

### 1. Sessions Table (`wp_amd_chatbot_sessions`)
Maintains unique guest and user chat sessions.
*   `id`: Primary key (bigint).
*   `session_token`: Unique hash stored in the visitor's `localStorage` (varchar).
*   `user_id`: WordPress user ID if the visitor is authenticated, defaults to NULL (bigint).
*   `ip_address`: Visitor IP address, used for rate limiting (varchar).
*   `created_at`: Row creation timestamp (datetime).
*   `updated_at`: Last activity timestamp (datetime).

### 2. Messages Table (`wp_amd_chatbot_messages`)
Stores message history for context window loading and conversation recovery.
*   `id`: Primary key (bigint).
*   `session_id`: Foreign key referencing `wp_amd_chatbot_sessions.id` (bigint).
*   `role`: The author role, either `user` or `bot` (varchar).
*   `content`: The raw text content of the message (longtext).
*   `tokens_used`: Estimated count of tokens consumed (int).
*   `created_at`: Row creation timestamp (datetime).

### 3. Knowledge Table (`wp_amd_chatbot_knowledge`)
Houses crawled URLs and ingested document text for RAG.
*   `id`: Primary key (int).
*   `title`: The resource title or URL source (varchar).
*   `content`: Sanitized plain text extracted from the source (longtext).
*   `source_type`: Origin type, such as `url` or `file` (varchar).
*   `source_id`: Associated attachment ID if from media upload, defaults to NULL (bigint).
*   `hash`: MD5 hash of the content to prevent duplicate indexing (varchar).
*   `created_at`: Ingestion timestamp (datetime).

---

## Message Lifecycle and Streaming Flow

When a user sends a message, it progresses through a backend cycle before streaming responses back to the browser:

```mermaid
sequenceDiagram
    participant Browser as Browser (Shadow DOM Widget)
    participant REST as WP REST API (/chat/send)
    participant DB as Custom DB (wpdb)
    participant LLM as Provider API (Claude / Gemini)

    Browser->>REST: 1. Send user message + Session token
    REST->>DB: 2. Locate or create session & save user message
    REST->>DB: 3. Clean keywords & query knowledge table (RAG lookup)
    DB-->>REST: Return top matching content blocks
    REST->>LLM: 4. Build prompt payload (System Prompt + RAG Context + History + Query)
    REST->>Browser: 5. Open SSE connection (text/event-stream)
    LLM-->>REST: 6. Stream tokens (Anthropic or Gemini response format)
    Note over REST: Normalize token chunks on the fly into Claude-format SSE delta events
    REST-->>Browser: 7. Forward normalized delta events
    Note over REST,DB: Connection closes: Write complete assistant response to messages table
```

---

## Multi-Provider Integration

The plugin abstracts LLM calls so that both Anthropic Claude and Google Gemini follow the same event format when streaming back to the client.

### Anthropic Claude
*   **Endpoint**: `https://api.anthropic.com/v1/messages`
*   **Headers**: Authenticated via `x-api-key`, requires `anthropic-version: 2023-06-01` and `content-type: application/json`.
*   **Models**: Supports `claude-opus-4-8` (recommended), `claude-sonnet-4-6`, and `claude-haiku-4-5`.
*   **API Edge Case**: The `temperature` parameter is skipped for newer Opus versions (Opus 4.7+) to prevent API validation errors.

### Google Gemini
*   **Endpoint**: `https://generativelanguage.googleapis.com/v1beta/models/{model}:streamGenerateContent`
*   **Headers**: The API key is sent via the `x-goog-api-key` header (instead of a query parameter) to prevent exposure in logs.
*   **Models**: Supports `gemini-2.5-flash` and `gemini-2.5-pro`.
*   **Buffer Processing**: The backend parses incoming JSON chunk fragments from Gemini's streaming output, keeping track of braces even when containing escaped string characters, and yields them as unified SSE deltas.

---

## Local Retrieval-Augmented Generation (RAG)

To provide precise context without the overhead of vector databases, the plugin implements a lightweight SQL-based keyword search:

### 1. Content Ingestion
*   **Web Crawler**: Ingests URL text using `wp_safe_remote_get()`. The HTML is stripped of scripts, styles, navigation headers, footers, and HTML tags, leaving sanitized text content.
*   **Exclusion Matching**: Before fetching an external URL, the crawler runs regex matches against patterns defined in the admin exclusions dashboard. Matched URLs are rejected.
*   **File Parser**: Accepts text (`.txt`) and JSON (`.json`) files. Uploaded files are validated, parsed, and converted to plain text entries before insertion into the database.
*   **Deduplication**: Generates an MD5 hash of the clean text. If the hash already exists in `wp_amd_chatbot_knowledge`, the duplicate ingestion is skipped.

### 2. Context Matching
*   Splits the user's incoming query into individual search words.
*   Filters out common stop words (e.g., "the", "and", "for", "with", "avec", "pour").
*   Constructs a dynamic SQL query containing `LIKE '%word%'` expressions connected by `OR` operators.
*   Retrieves the top 3 matches from the knowledge table, formats them, and appends them to the system prompt context.

---

## Interactive Artifacts Sandbox

When configured with Claude, the chatbot can generate UI components or code blocks that display in a dedicated panel beside the chat window.

1.  **Format Constraints**: The system prompt instructs Claude to wrap executable UI designs or code documents inside XML tags:
    ```xml
    <xml_artifact title="Interactive UI" type="html">
        <!-- HTML, inline CSS, and JavaScript -->
    </xml_artifact>
    ```
2.  **Streaming Interception**: The widget's client-side parser uses regular expressions to capture `<xml_artifact>` tags as they stream. The raw XML is removed from the chat history and replaced with a clean interface badge.
3.  **Security Sandboxing**: The code is rendered inside a side panel. To prevent cross-site scripting (XSS) risks, the HTML is loaded into an `iframe` configured with restricted sandbox attributes:
    ```html
    <iframe sandbox="allow-scripts" srcdoc="..."></iframe>
    ```
    This allows execution of the interactive scripting while preventing access to cookies, localStorage, the parent DOM, or the site's main administrative hooks.

---

## Security and Resilience Features

*   **REST API Authentication**: All client calls to the plugin's REST API endpoints require a valid WordPress security token (`X-WP-Nonce`) to block unauthorized cross-site requests.
*   **IP-Based Rate Limiting**: Request limits are enforced per visitor IP address using WordPress transients. If a visitor exceeds the configured request cap (e.g., 20 requests per minute), the API returns a `429 Too Many Requests` response.
*   **API Key Isolation**: Server API keys are stored in the database. They are never outputted into the HTML layout of the administration dashboard or sent to the client-side JavaScript bundle.
*   **XSS Protection**: Dynamic values (such as widget titles, system text, and colors) are rendered using native browser DOM creation APIs instead of string interpolation to prevent malicious content injection.
*   **Graceful Cleanup**: The `uninstall.php` handler removes all custom database tables, transient cache items, and plugin options from the database when the plugin is deleted.

---

## Installation and Setup

1.  **Upload the Plugin**:
    *   Compress the `amd-chatbot` directory into a `.zip` archive.
    *   Navigate to your WordPress Admin Dashboard, go to **Plugins** > **Add New** > **Upload Plugin**, and select the zip file.
    *   Alternatively, upload the `amd-chatbot` folder directly to your `/wp-content/plugins/` directory via SFTP.
2.  **Activate the Plugin**:
    *   Go to the **Plugins** menu and click **Activate** under **AMD Chatbot**.
    *   Activation automatically creates the three custom tables (`wp_amd_chatbot_sessions`, `wp_amd_chatbot_messages`, `wp_amd_chatbot_knowledge`) and sets default styling options.
3.  **Configure API Credentials**:
    *   Navigate to the new **AMD Chatbot** menu in your WordPress dashboard.
    *   Select your provider (Anthropic or Google Gemini).
    *   Enter your API Key and select your preferred model.
    *   Click **Save Settings**.
4.  **Populate the Knowledge Base**:
    *   Go to the **Knowledge Base** tab within the plugin settings.
    *   Add URLs to crawl or upload text documents containing information about your services, pricing, or FAQs.
    *   Verify the items are successfully indexed in the database list.
5.  **Exclude Paths (Optional)**:
    *   Go to the **Exclusions** section.
    *   Define any URLs, paths, or query parameters that the crawler should skip.

---

## License

This project is licensed under the GPLv2 or later. See the LICENSE file or the GNU website for details.
