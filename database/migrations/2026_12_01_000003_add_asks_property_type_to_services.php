<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a service asks "Residential or commercial?" on the Inquire page
 * (`services.asks_property_type`). Every service did; the furniture services
 * (Custom Stone Furniture) no longer do, as it is not needed for them for
 * now. The service form turns it back on.
 */
return new class extends Migration
{
    private const FURNITURE_TYPE = 'custom-stone-furniture';

    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->boolean('asks_property_type')->default(true);
        });

        DB::table('services')
            ->whereIn('service_type_id', DB::table('service_types')->where('slug', self::FURNITURE_TYPE)->select('id'))
            ->update(['asks_property_type' => false]);
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('asks_property_type');
        });
    }
};
