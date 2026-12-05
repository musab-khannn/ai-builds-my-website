# DECISIONS

## Key choices

### 1. Facts first, website second
The model never writes the website straight from raw sources. The pipeline is **sources → atomic facts (with evidence) → owner confirms → website from confirmed facts only**. This puts the golden rule ("never invent facts") into the data model itself. Every fact has a `source_id` and an `evidence` quote, so the owner can see where each line on their site came from.

### 2. Checking quotes in code catches hallucinations
The model has to return a verbatim quote for each fact. `FactExtractor::quoteIsIn()` normalises the quote and the source (case, punctuation, ₹/Rs) and checks the quote really appears in the source. If it doesn't, the fact is shown with a ⚠ warning, isn't auto-confirmed, and isn't included by "Confirm all". This is cheap, deterministic, and catches the most common failure: the model "remembering" a detail that isn't there.

### 3. Trust levels
- **Auto-confirmed:** facts from what the owner typed, the owner's files and the owner's answers, *if* the quote checks out.
- **Needs a click:** facts from web pages and web search. These are often about the wrong business or out of date.

### 4. Same-name businesses are separate candidates, never merged
Web search results are split into candidate businesses, and each candidate becomes its own source.
- If exactly one candidate matches the owner's hints (same phone, Google link, social handle or street), it is used.
- Otherwise every candidate stays **on hold**, and the owner is asked "Which one is yours?". Nothing from any candidate is used until they answer.

**Search that still works without paid quota.** On the free tier, Gemini's Google Search grounding often returns 429 (no quota). `WebSearch` tries grounding first, remembers for an hour if it isn't available, and falls back to:
- **OpenStreetMap Nominatim**, an official free API that returns real places with addresses. One query for "Theobroma, Mumbai" returns six separate outlets, so it is ideal for the "same name" problem.
- **DuckDuckGo** HTML results, for titles, links and snippets.

The model only organises these notes into candidates; it never adds to them. If every engine is rate-limited, the source is marked *failed* with a reason. The pipeline doesn't pretend the search found nothing.

### 5. Disagreements become questions, not guesses
- For single-valued keys (address, hours, email, phone…) the app compares *normalised* values. For example `+91 98200 12345`, `098200-12345` and `9820012345` count as the same phone number.
- Different values from **different sources** become a conflict question.
- Phones and emails can legitimately have several values, so the owner can tick more than one.
- Two numbers listed in the *same* source aren't treated as a conflict: that's a shop with two numbers.
- The site can't be generated while identity or conflict questions are open. Missing-info and blocked-source questions are optional.

### 6. Blocked sources are expected, not errors
- Instagram, Facebook and LinkedIn usually show a login wall to scripts. `LinkFetcher` detects this (HTTP 401/403/429/999, or login text on a nearly empty page) and marks the source **blocked**. The owner is then asked to paste the bio or details.
- No headless browsers, no logging in, and no getting around blocks: that is fragile and against the platforms' terms.
- Google Maps pages are built with JavaScript, so instead the app takes the place name and coordinates from the link itself and looks the business up with web search.

### 7. Some sections never touch the AI
**Contact, opening hours and gallery** are built directly from confirmed facts and uploads. A model has no reason to rewrite a phone number, and every rewrite is a chance to corrupt it. The AI only writes the "soft" copy (hero, about, services, pricing, FAQ).

### 8. A fact-check after generating
`FactGuard` scans the generated copy for:
- numbers that aren't in any fact ("500+ customers", "since 1998");
- emails that aren't in any fact;
- puffery ("best", "award-winning", "trusted by").

If it finds any, the model is told exactly what was wrong and gets one retry. Anything still left is shown on that section in the editor as a warning, so the owner decides.

### 9. Publishing is a snapshot
Publishing writes an immutable `publications` row, and `/s/{slug}` serves the latest snapshot. Editing after publishing never changes the live site until "Publish changes" is pressed. Rolling back to an earlier version would be a one-line change.

### 10. Gemini through plain REST, behind an interface
- `AiClient` has two methods, `json()` and `search()`.
- `GeminiClient` uses JSON mode for structured output and the `google_search` tool for grounded web search. It sends the key in the `x-goog-api-key` header, never in the URL or the logs, and backs off on 429 and 503 errors (free tier).
- `FakeAiClient` lets tests and keyless demos run offline. Switching to another provider means writing one class.

### 11. A simple stack
- Laravel 12, MySQL and Blade, with Tailwind from the CDN: no Node build step, so `composer install` plus `php artisan serve` is enough to run it.
- Research and generation run in the request, behind a "working…" overlay. That's simple, and each step takes about 10–40 seconds.

## What I cut (and why)

- **Background jobs and progress streaming.** The steps run synchronously. With real traffic I'd move `ResearchPipeline` and `SiteGenerator` into queued jobs that report progress per source.
- **Logins and multiple users.** It's a single-owner demo, so there are no accounts and no checks on who owns which business. In production every route would be limited to the owner.
- **Real hosting for the public URL.** Sites are served by the app itself at `/s/{slug}`. Custom domains or a static export to a CDN are left out.
- **Scraping behind logins, and headless browsers.** These were left out on purpose (see choice 6).
- **Image processing.** Photos are shown as uploaded: no resizing, cropping or WebP conversion.
- **Facts with several values for one item** (for example the same item at two different prices). These are kept as separate facts, not structured data.

## What's next

1. Queued jobs with live progress ("Reading menu.pdf… Searching the web…").
2. Version history and rollback for published sites.
3. Owner logins and per-business authorisation, and rate limiting on the AI endpoints.
4. Export the site as static HTML, or deploy it to Netlify or Cloudflare Pages with a custom domain.
5. Better extraction for structured documents (menus and price lists into item, variant and price), plus WhatsApp-catalogue import.
6. Hindi and Marathi copy generated from the same confirmed facts.
7. A periodic re-check: re-crawl the sources each month and tell the owner if their hours or phone number changed somewhere.
