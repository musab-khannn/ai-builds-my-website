<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per business the owner wants a website for.
        Schema::create('businesses', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('city')->nullable();
            $t->json('social_links')->nullable();      // list of URLs
            $t->string('google_business_url', 1000)->nullable();
            $t->json('other_links')->nullable();       // existing website, menus, etc.
            $t->text('owner_notes')->nullable();       // anything the owner typed
            // draft -> researched -> reviewed -> generated -> published
            $t->string('status')->default('draft');
            $t->string('slug')->unique()->nullable();
            $t->string('theme')->default('ocean');
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });

        // Files the owner uploaded (PDF menus, price lists, photos ...)
        Schema::create('uploads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('original_name');
            $t->string('path');
            $t->string('mime')->nullable();
            $t->string('kind');                         // pdf | image | text
            $t->longText('extracted_text')->nullable();
            $t->boolean('use_in_gallery')->default(false);
            $t->timestamps();
        });

        // Every place we read information from. Facts point back here.
        Schema::create('sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('type');                         // owner_input | file | social | google_business | website | web_search
            $t->string('label');
            $t->string('url', 2000)->nullable();
            $t->foreignId('upload_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('ok');        // ok | blocked | failed
            $t->string('status_reason')->nullable();
            $t->longText('content')->nullable();
            $t->timestamps();
        });

        // Atomic facts about the business, each with evidence.
        Schema::create('facts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('key');                          // phone, email, address, hours, service, price, ...
            $t->text('value');
            $t->text('evidence')->nullable();           // verbatim quote from the source
            $t->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            // pending: found, not yet confirmed | confirmed | rejected | conflict
            $t->string('status')->default('pending');
            $t->string('conflict_group')->nullable();
            $t->boolean('verified_quote')->default(false); // evidence really appears in the source text
            $t->timestamps();
        });

        // Things only the owner can answer (golden rule: never invent, ask).
        Schema::create('questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('kind');                         // identity | conflict | missing | blocked_source
            $t->string('fact_key')->nullable();
            $t->string('conflict_group')->nullable();
            $t->text('question');
            $t->json('options')->nullable();
            $t->text('answer')->nullable();
            $t->string('status')->default('open');      // open | answered | skipped
            $t->timestamps();
        });

        // The editable website, one row per section.
        Schema::create('site_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->string('type');                         // hero | about | services | pricing | gallery | hours | contact | faq
            $t->unsignedInteger('position')->default(0);
            $t->json('content');
            $t->boolean('visible')->default(true);
            $t->boolean('edited_by_user')->default(false);
            $t->json('warnings')->nullable();           // fact-check warnings for this section
            $t->timestamps();
        });

        // Immutable snapshot of what is live at the public URL.
        Schema::create('publications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained()->cascadeOnDelete();
            $t->json('snapshot');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['publications', 'site_sections', 'questions', 'facts', 'sources', 'uploads', 'businesses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
