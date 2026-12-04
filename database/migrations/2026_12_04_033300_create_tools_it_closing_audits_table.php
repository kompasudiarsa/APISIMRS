<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
// Jhon | 2026-12-04 11:33 WITA | TAMBAH: audit khusus koreksi tanggal; tanpa salinan nama/RM pasien atau kredensial.
class CreateToolsItClosingAuditsTable extends Migration
{
    public function up()
    {
        Schema::connection('pgsql')->create('tools_it_closing_audits', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->string('registration_norec',64)->index(); $table->string('actor_id',100);
            $table->timestamp('old_tglpulang')->nullable(); $table->timestamp('old_tglclosing')->nullable();
            $table->timestamp('new_tglpulang'); $table->timestamp('new_tglclosing');
            $table->text('reason'); $table->timestamp('created_at');
        });
    }
    public function down() { Schema::connection('pgsql')->dropIfExists('tools_it_closing_audits'); }
}
