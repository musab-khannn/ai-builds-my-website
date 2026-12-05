# AI Builds My Website

A Laravel + MySQL app that turns whatever a small business owner already has (business name and city, social links, a Google Business listing, PDFs, price lists, photos) into a website that is ready to publish.

**Golden rule: never invent facts.** Every sentence on the generated site comes from a fact the owner has confirmed, and every fact shows where it came from. When the app is unsure, it asks the owner.

**Demo video (about 5 minutes, captioned):** [demo.webm](https://github.com/musab-khannn/ai-builds-my-website/releases/download/v1.0/demo.webm), from the [v1.0 release](https://github.com/musab-khannn/ai-builds-my-website/releases/tag/v1.0). It builds and publishes websites for two real Mumbai businesses with real Gemini: Bombay Sweet Shop (website and Instagram, where Instagram's login wall is detected) and Theobroma (a name shared by many outlets, so the app asks which one).

## How it works

```
1. Inputs ──► 2. Research ──► 3. Review facts & answer questions ──► 4. Generate & edit ──► 5. Publish
```

1. **Inputs.** Any mix of name, city, social links, Google Business link, other links, files (PDF, JPG, PNG, WEBP, TXT, CSV) and free-text notes.
2. **Research** (`app/Services/Research`)
   - **Files:** text PDFs are parsed locally with `smalot/pdfparser`. Scanned PDFs and photos (for example a photographed price list) are transcribed by Gemini.
   - **Links:** each link is fetched and converted to text, including schema.org JSON-LD and meta tags. Login walls, bot blocks and pages built only with JavaScript are detected and marked **blocked**.
   - **Web search:** uses Gemini with Google Search grounding when the key has quota for it. Free-tier keys often have no grounding quota, so the app then falls back to free sources: **OpenStreetMap Nominatim** (real places with addresses, which is good for spotting branches and same-name businesses) and **DuckDuckGo** result snippets. Either way, the results are split into separate *candidate businesses*, so several businesses with the same name never get merged.
   - **Facts:** Gemini extracts atomic facts (phone, address, hours, service, price…). Each fact comes with a **verbatim quote** from its source, and the app checks that the quote really appears in the source text. If it doesn't, the fact is flagged and never auto-confirmed.
3. **Review**
   - The owner sees every fact with its source and quote, and can mark it right or wrong, edit it, or add new ones.
   - **Questions** are generated for:
     - *identity*: several businesses share the name, so the owner picks one;
     - *conflict*: different sources disagree, for example two phone numbers or two addresses;
     - *missing*: there is no contact detail, address or offering;
     - *blocked source*: Instagram showed a login wall, so the owner can paste the bio.
   - The site can't be generated until the identity and conflict questions are answered.
4. **Generate** (`app/Services/Site`)
   - The model writes the copy for hero, about, services, pricing and FAQ from **confirmed facts only**.
   - `FactGuard` then checks the copy: any number, email or claim like "best" or "award-winning" that isn't in a fact is flagged, and the model gets one retry with the problems listed.
   - **Contact, hours and gallery are built straight from facts, with no AI**, so a phone number can never be "improved".
5. **Edit and publish**
   - Edit any field, hide or reorder sections, or **regenerate one section** with an optional instruction such as "shorter" or "mention home delivery". You can also change the colour theme and see a live preview.
   - **Publish** saves an immutable snapshot and serves it at `/s/{slug}`. Later edits don't change the live site until you publish again.

Everything (inputs, uploads, sources, facts, questions, sections and published snapshots) is stored in MySQL.

## Setup

Requirements: PHP 8.2+, Composer, MySQL or MariaDB.

```bash
git clone https://github.com/musab-khannn/ai-builds-my-website.git
cd ai-builds-my-website
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```dotenv
DB_DATABASE=ai_builds_my_website   # create this database first
DB_USERNAME=root
DB_PASSWORD=

AI_DRIVER=gemini
GEMINI_API_KEY=your-key-here        # free key: https://aistudio.google.com/apikey
GEMINI_MODEL=gemini-flash-latest
WEB_SEARCH_ENABLED=true
```

```bash
php artisan migrate
php artisan serve
```

Open http://127.0.0.1:8000. No API key is stored in the repo: `.env` is git-ignored and `.env.example` has an empty key.

**No key?** Set `AI_DRIVER=fake`. An offline rule-based extractor finds phones, emails, hours and prices with regexes and builds plain sections. The whole flow still works, just without the AI writing.

## Tests

```bash
php artisan test
```

The feature tests run on SQLite with a stub AI. They cover:
- the full flow: inputs → conflict question → generate → publish → public URL, including the rule that later edits don't change the live site;
- a hallucinated fact (its quote isn't in the source) staying unconfirmed;
- two businesses with the same name making the owner choose, with nothing used before they do;
- a blocked Instagram page asking the owner to paste its details;
- `FactGuard` catching invented numbers and puffery;
- phone numbers in different formats being treated as the same number.

## Project map

| Path | What it does |
|---|---|
| `app/Services/Ai/GeminiClient.php` | Gemini REST client: JSON mode, Google Search grounding, retries; the key is sent in a header |
| `app/Services/Ai/FakeAiClient.php` | Offline driver for tests or when there is no key |
| `app/Services/Research/ResearchPipeline.php` | Runs the research step from start to finish |
| `app/Services/Research/LinkFetcher.php` | Fetches pages, detects blocked ones and handles Google Maps links |
| `app/Services/Research/FileReader.php` | Reads PDFs, images and text files |
| `app/Services/Research/WebSearch.php` | Gemini grounded search, with OpenStreetMap + DuckDuckGo as a free fallback |
| `app/Services/Research/IdentityResolver.php` | Web search and handling of same-name businesses |
| `app/Services/Research/FactExtractor.php` | Extracts facts and verifies their quotes |
| `app/Services/Research/QuestionPlanner.php` | Creates conflict, missing and blocked-source questions |
| `app/Services/Site/SiteGenerator.php` | Writes the site from confirmed facts |
| `app/Services/Site/FactGuard.php` | Fact-checks the generated copy |
| `resources/views/site/page.blade.php` | The public website template (responsive, with schema.org LocalBusiness data) |

See [DECISIONS.md](DECISIONS.md) for the key choices, what was cut and what comes next.

*Built with AI-assisted development (Claude Code).*
