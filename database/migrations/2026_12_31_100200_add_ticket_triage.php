<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tri des tickets de contact par la modération :
 * - catégories administrables (ticket_categories) : l'ancienne ENUM devient un slug libre ;
 * - priorité et assignation à un membre du staff ;
 * - étiquettes multiples (ticket_tags, contact_ticket_tag).
 */
return new class extends Migration
{
    /** Catégories historiques (l'ancienne ENUM), conservées avec leurs slugs. */
    private const LEGACY_CATEGORIES = [
        ['assistance', 'Demande d\'assistance', '#0284c7', 'normal'],
        ['competition_request', 'Demande de compétition', '#7c3aed', 'normal'],
        ['restriction_contest', 'Contestation de restriction', '#d99a1e', 'high'],
        ['member_report', 'Signalement de membre(s)', '#dc2626', 'high'],
        ['bug_report', 'Signalement de bug', '#059669', 'normal'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('ticket_categories')) {
            Schema::create('ticket_categories', function (Blueprint $table) {
                $table->increments('id');
                $table->string('slug', 64)->unique();
                $table->string('label', 100);
                $table->string('description', 255)->nullable();
                $table->string('color', 7)->default('#6b7280');
                $table->enum('default_priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
                $table->unsignedSmallInteger('position')->default(0);
                $table->boolean('is_active')->default(true);
                $table->dateTime('created_at')->useCurrent();
            });
        }

        foreach (self::LEGACY_CATEGORIES as $i => [$slug, $label, $color, $priority]) {
            DB::table('ticket_categories')->insertOrIgnore([
                'slug' => $slug, 'label' => $label, 'color' => $color, 'default_priority' => $priority, 'position' => $i + 1,
            ]);
        }

        // ENUM figée → slug d'une catégorie de ticket_categories.
        DB::statement('ALTER TABLE contact_tickets MODIFY category VARCHAR(64) NOT NULL');

        if (! Schema::hasColumn('contact_tickets', 'priority')) {
            Schema::table('contact_tickets', function (Blueprint $table) {
                $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal')->after('status');
                $table->integer('assigned_to')->nullable()->after('priority');
                $table->dateTime('assigned_at')->nullable()->after('assigned_to');

                $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
                $table->index('priority');
                $table->index('category');
            });
        }

        if (! Schema::hasTable('ticket_tags')) {
            Schema::create('ticket_tags', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 50)->unique();
                $table->string('color', 7)->default('#6b7280');
                $table->dateTime('created_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('contact_ticket_tag')) {
            Schema::create('contact_ticket_tag', function (Blueprint $table) {
                $table->integer('ticket_id');
                $table->unsignedInteger('tag_id');
                $table->primary(['ticket_id', 'tag_id']);
                $table->index('tag_id');

                $table->foreign('ticket_id')->references('id')->on('contact_tickets')->cascadeOnDelete();
                $table->foreign('tag_id')->references('id')->on('ticket_tags')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_ticket_tag');
        Schema::dropIfExists('ticket_tags');

        if (Schema::hasColumn('contact_tickets', 'priority')) {
            Schema::table('contact_tickets', function (Blueprint $table) {
                $table->dropForeign(['assigned_to']);
                $table->dropIndex(['priority']);
                $table->dropIndex(['category']);
                $table->dropColumn(['priority', 'assigned_to', 'assigned_at']);
            });
        }

        // Retour à l'ENUM : les tickets d'une catégorie ajoutée passent en « assistance ».
        $legacy = array_column(self::LEGACY_CATEGORIES, 0);
        DB::table('contact_tickets')->whereNotIn('category', $legacy)->update(['category' => 'assistance']);
        DB::statement("ALTER TABLE contact_tickets MODIFY category ENUM('" . implode("','", $legacy) . "') NOT NULL");

        Schema::dropIfExists('ticket_categories');
    }
};
