<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('vegetables', function (Blueprint $table) {
            $table->integer('stock_quantity')->default(0)->after('price');
            $table->enum('status', ['active', 'inactive', 'sold_out'])->default('active')->after('stock_quantity');
            $table->unsignedBigInteger('category_id')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('vegetables', function (Blueprint $table) {
            $table->dropColumn(['stock_quantity', 'status', 'category_id']);
        });
    }
};
