<?php

namespace App\Traits;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

trait HasIsActive
{
    public function initializeHasIsActive(): void
    {
        if ($this->hasIsActiveColumn()) {
            $this->mergeFillable(['is_active']);
            $this->casts = array_merge($this->casts, ['is_active' => 'boolean']);
        }
    }

    protected static function bootHasIsActive(): void
    {
        static::addGlobalScope('active', function (Builder $q) {
            $model = $q->getModel();

            if ($model->hasIsActiveColumn()) {
                $q->where($model->getTable() . '.is_active', true);
            }
        });
    }

    protected function hasIsActiveColumn(): bool
    {
        static $processCache = [];

        $connection = $this->getConnection();
        $connectionKey = implode('|', [
            $connection->getName(),
            $connection->getDatabaseName(),
            $connection->getTablePrefix(),
        ]);
        $request = request();
        $requestCacheKey = 'has_is_active_column_map_' . sha1($connectionKey);

        if ($request->route() !== null) {
            if ($request->attributes->has($requestCacheKey)) {
                $tables = $request->attributes->get($requestCacheKey);
            } else {
                $tables = $this->loadIsActiveTableMap($connection);
                $request->attributes->set($requestCacheKey, $tables);
            }
        } else {
            if (!array_key_exists($connectionKey, $processCache)) {
                $processCache[$connectionKey] = $this->loadIsActiveTableMap($connection);
            }

            $tables = $processCache[$connectionKey];
        }

        $table = $this->getTable();

        if (is_array($tables)) {
            $physicalTable = strtolower($connection->getTablePrefix() . $table);
            return isset($tables[$physicalTable]);
        }

        return Schema::connection($connection->getName())->hasColumn($table, 'is_active');
    }

    private function loadIsActiveTableMap(Connection $connection): ?array
    {
        $driver = $connection->getDriverName();
        $query = match ($driver) {
            'mysql' => 'SELECT table_name FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name = ?',
            'pgsql' => 'SELECT table_name FROM information_schema.columns WHERE table_schema = ANY(current_schemas(false)) AND column_name = ?',
            'sqlsrv' => 'SELECT table_name FROM information_schema.columns WHERE table_catalog = DB_NAME() AND column_name = ?',
            'sqlite' => "SELECT tables.name AS table_name FROM sqlite_master AS tables JOIN pragma_table_info(tables.name) AS columns ON columns.name = ? WHERE tables.type IN ('table', 'view')",
            default => null,
        };

        if ($query === null) {
            return null;
        }

        try {
            $tables = [];
            foreach ($connection->select($query, ['is_active']) as $row) {
                $tables[strtolower((string) $row->table_name)] = true;
            }

            return $tables;
        } catch (Throwable) {
            return null;
        }
    }


    public function scopeWithInactive(Builder $q)
    {
        return $q->withoutGlobalScope('active');
    }
    
    public function scopeInactive(Builder $q)
    {
        return $q->withInactive()->where($q->getModel()->getTable() . '.is_active', false);
    }

    /**
     * Retrieve the model for a bound value (route model binding).
     * Override to include inactive records for admin operations.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->withInactive()->where($field ?? $this->getRouteKeyName(), $value)->firstOrFail();
    }
}
