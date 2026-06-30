# AMD Chatbot — Guide de Fonctionnement Technique

Ce document explique en détail le fonctionnement interne de l'extension **AMD Chatbot**, son architecture de données, le cycle de vie d'un message, la compatibilité multi-modèle (Claude & Gemini), le fonctionnement du crawler de connaissances et le traitement des artefacts en front-end.

---

## 1. Structure Globale des Fichiers

L'extension est structurée pour séparer proprement la logique d'administration (backend) et l'intégration du widget (frontend) :

```text
amd-chatbot/
├── includes/
│   ├── class-amd-chatbot-admin.php  # Gère l'administration, les formulaires, le crawler et les téléversements.
│   └── class-amd-chatbot-public.php # Gère le rendu du widget (Shadow DOM) et les endpoints REST API.
└── amd-chatbot.php                  # Fichier d'activation, déclaration des constantes et hooks SQL.
```

---

## 2. Architecture de la Base de Données

Lors de l'activation, le plugin crée trois tables SQL sur mesure pour gérer le chatbot sans ralentir WordPress :

1.  **`wp_amd_chatbot_sessions`** : Enregistre chaque session unique. Le client stocke un token aléatoire persistant dans le `localStorage` de son navigateur. Si le visiteur se connecte, l'extension lie automatiquement son ID WordPress à la session.
2.  **`wp_amd_chatbot_messages`** : Enregistre chaque message échangé. Le champ `role` identifie le locuteur (`user` ou `bot`). Cela permet de charger l'historique de discussion si le visiteur rafraîchit la page.
3.  **`wp_amd_chatbot_knowledge`** : Stocke toutes les ressources textuelles de connaissances nettoyées. Le champ `hash` (MD5) évite d'indexer plusieurs fois le même document.

---

## 3. Cycle de Vie d'un Message (Envoi & Réception)

Voici le parcours technique effectué de l'envoi d'un message jusqu'au streaming de la réponse de l'IA (normalisé en SSE) :

```mermaid
sequenceDiagram
    participant Visiteur as Navigateur (Widget Shadow DOM)
    participant REST as REST API WP (/chat/send)
    participant DB as Base de Données (SQL)
    participant API as API Claude / Gemini

    Visiteur->>REST: 1. Envoie Message + Token Session
    REST->>DB: 2. Sauvegarde le message de l'utilisateur
    REST->>DB: 3. Analyse la requête & recherche les connaissances (RAG)
    DB-->>REST: Retourne les textes pertinents
    REST->>API: 4. Route et formate selon le fournisseur choisi (Claude ou Gemini)
    REST->>Visiteur: 5. Initie la connexion SSE (Server-Sent Events)
    API-->>REST: 6. Envoie la réponse en streaming (Format Anthropic ou Google)
    Note over REST: Normalisation à la volée vers format SSE Claude
    REST-->>Visiteur: 7. Relaye les tokens traduits au Widget
    Note over REST,DB: Connexion fermée : REST sauvegarde la réponse complète du bot en BDD
```

---

## 4. Support Multi-Fournisseur (Claude & Gemini)
L'extension s'adapte automatiquement selon le fournisseur sélectionné en administration. **Les deux flux sont normalisés côté serveur** vers le même format d'événement SSE (`content_block_delta`) attendu par le widget — le front-end ne dépend donc pas du fournisseur.

*   **Anthropic Claude** :
    *   *Endpoint* : `https://api.anthropic.com/v1/messages`
    *   *Headers* : Authentification `x-api-key` + `anthropic-version: 2023-06-01`.
    *   *Modèles* : `claude-opus-4-8` (recommandé), `claude-sonnet-4-6`, `claude-haiku-4-5`.
    *   *Note API* : le paramètre `temperature` n'est **pas** envoyé aux modèles Opus 4.7+ (qui le rejettent avec une erreur 400) ; il l'est uniquement pour Sonnet / Haiku.
*   **Google Gemini** :
    *   *Endpoint* : `https://generativelanguage.googleapis.com/v1beta/models/{model}:streamGenerateContent`
    *   *Headers* : la clé est transmise via l'en-tête `x-goog-api-key` (et non en paramètre d'URL, pour éviter qu'elle apparaisse dans les journaux).
    *   *Modèles* : `gemini-2.5-flash`, `gemini-2.5-pro`.
    *   *Adaptation* : le backend reconstitue les objets JSON complets du flux Gemini (analyse d'accolades tenant compte des chaînes échappées) et les convertit à la volée au format SSE standard.

## 4 bis. Sécurité & Robustesse

*   **Authentification des requêtes** : les endpoints REST exigent un nonce WordPress (`X-WP-Nonce`) — les appels inter-sites sont rejetés (403).
*   **Limitation de débit (rate limiting)** : un compteur par adresse IP (transients WordPress) plafonne le nombre de requêtes par minute (configurable). Au-delà, le visiteur reçoit une erreur 429 — protège le budget API contre les abus.
*   **Gestion des erreurs en streaming** : toute erreur fournisseur (HTTP ≥ 400) ou de connexion est convertie en événement SSE `{"type":"error"}` et affichée proprement dans le widget, au lieu de laisser l'indicateur de saisie tourner indéfiniment.
*   **Clé API** : stockée en base, jamais renvoyée au navigateur ni affichée dans le HTML d'administration. Laisser le champ vide conserve la clé existante.
*   **Injection sûre** : la configuration du widget est transmise au JavaScript via `wp_json_encode` et le DOM est construit par l'API DOM (aucune interpolation de chaîne dans le code), éliminant tout risque d'injection via le titre/message de bienvenue.
*   **Désinstallation propre** : `uninstall.php` supprime les tables et options à la suppression de l'extension.

---

## 5. Fonctionnement du Système de Connaissances (RAG Local)

Pour répondre précisément aux questions des clients sur l'entreprise ou les services, le chatbot utilise un système de recherche par mots-clés (correspondance SQL `LIKE`, et non vectorielle/sémantique) :

### A. Ingestion (Crawler & Fichiers)
*   **Web Crawler** : Lorsque vous entrez une URL dans l'administration, le plugin utilise `wp_safe_remote_get()` pour charger le code source HTML. Il nettoie la page des balises `<script>` et `<style>`, supprime le balisage HTML, compresse les espaces blancs superflus et sauvegarde le texte brut.
*   **Contrôle d'Exclusions** : Avant d'initier le crawl, le plugin compare l'URL avec les chemins déclarés dans l'onglet des exclusions. Si une correspondance est trouvée, le crawl est immédiatement annulé.
*   **Fichiers (.txt, .json)** : Le plugin extrait le contenu textuel brut directement à partir des fichiers importés.

### B. Recherche de Contexte (RAG)
Lorsqu'un message est soumis, la méthode `query_knowledge_base()` :
1.  Divise la phrase en mots-clés et filtre les mots vides courts (ex: *le, la, de, pour*).
2.  Génère une requête SQL dynamique combinant des conditions `LIKE` pour rechercher ces mots-clés dans la table de connaissances `wp_amd_chatbot_knowledge`.
3.  Récupère les 3 documents les plus pertinents et les injecte sous forme de contexte délimité directement dans les consignes système de l'API Claude.

---

## 6. Rendu des Artefacts Interactifs

Les artefacts permettent à Claude de générer des documents de code autonomes affichés dans un volet latéral séparé en dehors de la discussion principale.

1.  **Formatage API** : Claude est consigné à utiliser des balises personnalisées lorsqu'il génère du code interactif :
    ```xml
    <xml_artifact title="Nom de l'interface" type="html">
        <!-- Code HTML/CSS/JS ici -->
    </xml_artifact>
    ```
2.  **Shadow DOM Isolation** : Le script frontend intercepte ces balises à l'aide d'expressions régulières en cours de streaming. Il masque ces balises brutes du fil de discussion principal pour afficher un badge neutre `[Artefact généré]`.
3.  **Bac à sable sécurisé (Sandbox)** : Le widget élargit sa boîte de dialogue et ouvre un panneau latéral. Si l'artefact est de type `html`, il injecte le code brut dans une `iframe` dotée de l'attribut `sandbox="allow-scripts"` afin d'exécuter le code de manière totalement isolée et sécurisée.
