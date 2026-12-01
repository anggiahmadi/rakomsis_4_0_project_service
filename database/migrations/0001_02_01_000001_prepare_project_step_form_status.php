<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Schema::getForeignKeys('form_project_step') as $foreignKey) {
            if ($foreignKey['columns'] === ['form_template_id']
                && $foreignKey['foreign_table'] === 'form_project_step_template') {
                Schema::table('form_project_step', function (Blueprint $table) {
                    $table->dropForeign(['form_template_id']);
                });
            }
        }

        if (Schema::hasColumn('form_project_step', 'template_form_id')
            && ! Schema::hasColumn('form_project_step', 'form_template_id')) {
            Schema::table('form_project_step', function (Blueprint $table) {
                $table->renameColumn('template_form_id', 'form_template_id');
            });
        }

        if (! Schema::hasColumn('form_project_step', 'status')) {
            Schema::table('form_project_step', function (Blueprint $table) {
                $table->enum('status', ['draft', 'posted'])->default('draft');
            });
        }
    }

    public function down(): void
    {
        // Existing databases may already have the status column.
    }
};
