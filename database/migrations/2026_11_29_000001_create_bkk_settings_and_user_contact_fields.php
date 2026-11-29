<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 40)->nullable()->after('email');
            }
            if (! Schema::hasColumn('users', 'avatar_path')) {
                $table->string('avatar_path', 255)->nullable()->after('phone');
            }
        });

        if (! Schema::hasTable('bkk_settings')) {
            Schema::create('bkk_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bkk_settings');

        Schema::table('users', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['phone', 'avatar_path'],
                fn (string $col) => Schema::hasColumn('users', $col)
            ));
            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};

