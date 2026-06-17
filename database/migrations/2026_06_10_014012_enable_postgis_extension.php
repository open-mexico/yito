<?php

use Clickbar\Magellan\Schema\MagellanSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (config('database.default') === 'pgsql') {
            MagellanSchema::enablePostgisIfNotExists($this->connection);
        }
    }

    public function down(): void
    {
        if (config('database.default') === 'pgsql') {
            MagellanSchema::disablePostgisIfExists($this->connection);
        }
    }
};
