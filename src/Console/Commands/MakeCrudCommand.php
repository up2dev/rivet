<?php

namespace Rivet\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Generates the four classes of a CRUD from an existing table, using stubs/.
 */
class MakeCrudCommand extends Command
{
    private const RESERVED_COLUMNS = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * SQL types by family: cast, validation rule and migration method.
     */
    private const TYPES = [
        'boolean' => ['types' => ['boolean', 'bool', 'tinyint'], 'rule' => 'boolean', 'method' => 'boolean'],
        'integer' => ['types' => ['integer', 'int', 'int2', 'int4', 'smallint', 'mediumint'], 'rule' => 'integer', 'method' => 'integer'],
        'bigint' => ['types' => ['bigint', 'int8'], 'cast' => 'integer', 'rule' => 'integer', 'method' => 'bigInteger'],
        'float' => ['types' => ['decimal', 'numeric', 'float', 'float4', 'float8', 'double', 'real'], 'rule' => 'numeric', 'method' => 'decimal'],
        'date' => ['types' => ['date'], 'rule' => 'date', 'method' => 'date'],
        'datetime' => ['types' => ['datetime', 'timestamp', 'timestamptz'], 'rule' => 'date', 'method' => 'dateTime'],
        'array' => ['types' => ['json', 'jsonb'], 'rule' => 'array', 'method' => 'json'],
        'text' => ['types' => ['text', 'mediumtext', 'longtext'], 'cast' => null, 'rule' => 'string', 'method' => 'text'],
        'string' => ['types' => [], 'cast' => null, 'rule' => 'string', 'method' => 'string'],
    ];

    protected $signature = 'rivet:make:crud
        {table : The existing table}
        {--model= : The model name (default: singular of the table)}
        {--migration : Also generate a migration of the current table}
        {--force : Overwrite the existing files}';

    protected $description = 'Generate the model, repository, controller and validator of an existing table';

    public function handle(): int
    {
        $table = $this->argument('table');

        if (! Schema::hasTable($table)) {
            $this->components->error("Table {$table} does not exist.");

            return self::FAILURE;
        }

        $model = $this->option('model') ?: Str::studly(Str::singular($table));
        $columns = array_filter(
            Schema::getColumns($table),
            fn (array $column) => ! in_array($column['name'], self::RESERVED_COLUMNS)
        );
        $relations = $this->findRelations($table);

        $this->write('model', "app/Data/Models/{$model}.php", [
            'model' => $model, 'table' => $table, ...$this->describeModel($table, $columns, $relations),
        ]);
        $this->write('repository', "app/Data/Repositories/{$model}Repository.php", [
            'model' => $model,
            'filters' => $this->export($this->findFilters($columns, $relations)),
            'exposedRelationsHint' => $relations
                ? ' Detected here: '.implode(', ', array_keys($relations)).'.'
                : '',
        ]);
        $this->write('controller', "app/Http/Controllers/{$model}Controller.php", ['model' => $model]);
        $this->write('validator', "app/Data/Validators/{$model}Validator.php", [
            'model' => $model, 'rules' => $this->export($this->findRules($table, $columns)),
        ]);

        if ($this->option('migration')) {
            $this->write(
                'migration', 'database/migrations/'.date('Y_m_d_His')."_create_{$table}_table.php",
                ['table' => $table, 'columns' => implode("\n            ", $this->findMigrationLines($table, $columns))]
            );
        }

        $this->showRoutes($model, $table);

        return self::SUCCESS;
    }

    /**
     * BelongsTo relations deduced from the single-column foreign keys.
     *
     * @return array<string, array{column: string, model: string, table: string, foreign: string}> By relation name
     */
    private function findRelations(string $table): array
    {
        $relations = [];

        foreach (Schema::getForeignKeys($table) as $key) {
            if (count($key['columns']) === 1) {
                $relations[Str::camel(Str::beforeLast($key['columns'][0], '_id'))] = [
                    'column' => $key['columns'][0],
                    'model' => Str::studly(Str::singular($key['foreign_table'])),
                    'table' => $key['foreign_table'],
                    'foreign' => $key['foreign_columns'][0],
                ];
            }
        }

        return $relations;
    }

    private function describeModel(string $table, array $columns, array $relations): array
    {
        $casts = [];

        foreach ($columns as $column) {
            $family = $this->familyOf($column);
            $cast = array_key_exists('cast', self::TYPES[$family]) ? self::TYPES[$family]['cast'] : $family;

            if ($cast) {
                $casts[$column['name']] = $cast;
            }
        }

        $has_soft_deletes = Schema::hasColumn($table, 'deleted_at');
        $imports = array_unique(array_filter([
            $relations ? 'Illuminate\\Database\\Eloquent\\Relations\\BelongsTo' : null,
            $has_soft_deletes ? 'Illuminate\\Database\\Eloquent\\SoftDeletes' : null,
            // The users belong to the application's own user model.
            in_array('users', array_column($relations, 'table')) ? config('crud.user_model') : null,
            'Rivet\\Data\\Models\\BaseModel',
        ]));
        sort($imports);

        $methods = '';

        foreach ($relations as $name => $relation) {
            $related = $relation['table'] === 'users'
                ? class_basename(config('crud.user_model'))
                : $relation['model'];
            $methods .= "\n    public function {$name}(): BelongsTo\n    {\n"
                ."        return \$this->belongsTo({$related}::class);\n    }\n";
        }

        return [
            'imports' => implode("\n", array_map(fn (string $class) => "use {$class};", $imports)),
            'traits' => $has_soft_deletes ? "    use SoftDeletes;\n\n    protected \$hidden = ['deleted_at'];\n\n" : '',
            'fillable' => $this->export(array_column($columns, 'name')),
            'casts' => Str::replace("\n", "\n    ", $this->export($casts)),
            'relations' => $methods,
        ];
    }

    private function findFilters(array $columns, array $relations): array
    {
        $names = array_diff(array_column($columns, 'name'), array_column($relations, 'column'));
        $filters = array_combine($names, $names);

        foreach (array_keys($relations) as $relation) {
            $filters[$relation] = "relation.{$relation}";
        }

        return $filters;
    }

    private function findRules(string $table, array $columns): array
    {
        $unique = $this->findUniqueColumns($table);
        $foreign_keys = array_column($this->findRelations($table), null, 'column');
        $rules = [];

        foreach ($columns as $column) {
            $name = $column['name'];
            $rule = self::TYPES[$this->familyOf($column)]['rule'];
            $is_email = $name === 'email' || Str::endsWith($name, '_email');

            $rules[$name] = implode('|', array_filter([
                match (true) {
                    $column['nullable'] => 'nullable',
                    // The database fills it when the client leaves it out.
                    ! is_null($column['default']) => 'sometimes',
                    default => 'required',
                },
                $is_email ? 'email' : $rule,
                $rule === 'string' && preg_match('/\((\d+)\)/', $column['type'], $length) ? "max:{$length[1]}" : null,
                isset($foreign_keys[$name])
                    ? "exists:{$foreign_keys[$name]['table']},{$foreign_keys[$name]['foreign']}"
                    : null,
                $unique->contains($name) ? "unique:{$table},{$name},:ID:" : null,
            ]));
        }

        return $rules;
    }

    private function findUniqueColumns(string $table): Collection
    {
        return collect(Schema::getIndexes($table))
            ->filter(fn (array $index) => $index['unique'] && ! $index['primary'] && count($index['columns']) === 1)
            ->pluck('columns.0');
    }

    /**
     * @return string[]
     */
    private function findMigrationLines(string $table, array $columns): array
    {
        $relations = array_column($this->findRelations($table), null, 'column');
        $unique = $this->findUniqueColumns($table);
        $lines = ['$table->id();'];

        foreach ($columns as $column) {
            $relation = $relations[$column['name']] ?? null;
            $method = $relation ? 'foreignId' : self::TYPES[$this->familyOf($column)]['method'];

            $length = $method === 'string' && preg_match('/\((\d+)\)/', $column['type'], $match)
                ? ", {$match[1]}"
                : '';

            $lines[] = "\$table->{$method}('{$column['name']}'{$length})"
                .($column['nullable'] ? '->nullable()' : '')
                .$this->describeDefault($column)
                .($unique->contains($column['name']) ? '->unique()' : '')
                .($relation ? "->constrained('{$relation['table']}')" : '').';';
        }

        if (Schema::hasColumn($table, 'created_at')) {
            $lines[] = '$table->timestamps();';
        }

        if (Schema::hasColumn($table, 'deleted_at')) {
            $lines[] = '$table->softDeletes();';
        }

        return $lines;
    }

    private function describeDefault(array $column): string
    {
        $default = $column['default'];

        if (is_null($default) || Str::upper($default) === 'NULL') {
            return '';
        }

        if (Str::startsWith(Str::upper($default), 'CURRENT_TIMESTAMP')) {
            return '->useCurrent()';
        }

        // PostgreSQL adds the type: 'draft'::character varying.
        $value = trim(Str::before($default, '::'), "'\"");

        return '->default('.match (true) {
            $this->familyOf($column) === 'boolean' => in_array($value, ['1', 'true']) ? 'true' : 'false',
            is_numeric($value) => $value,
            default => var_export($value, true),
        }.')';
    }

    private function familyOf(array $column): string
    {
        // MySQL booleans are tinyint(1); other tinyint are numbers.
        if ($column['type_name'] === 'tinyint' && $column['type'] !== 'tinyint(1)' && $column['type'] !== 'tinyint') {
            return 'integer';
        }

        foreach (self::TYPES as $family => $definition) {
            if (in_array($column['type_name'], $definition['types'])) {
                return $family;
            }
        }

        return 'string';
    }

    /**
     * @param  array<string, string>  $values
     */
    private function write(string $stub, string $path, array $values): void
    {
        if (File::exists(base_path($path)) && ! $this->option('force')) {
            $this->components->warn("{$path} already exists, use --force to overwrite it.");

            return;
        }

        $content = File::get(__DIR__."/../../../stubs/{$stub}.stub");

        foreach ($values as $key => $value) {
            $content = str_replace("{{ {$key} }}", $value, $content);
        }

        File::ensureDirectoryExists(dirname(base_path($path)));
        File::put(base_path($path), $content);
        $this->components->info("{$path} created.");
    }

    /**
     * A list on one line, or a map with one entry per line, as PHP code.
     */
    private function export(array $values): string
    {
        if (empty($values)) {
            return '[]';
        }

        if (array_is_list($values)) {
            return "['".implode("', '", $values)."']";
        }

        $lines = array_map(
            fn (string $key, string $value) => "        '{$key}' => '{$value}',\n", array_keys($values), $values
        );

        return "[\n".implode('', $lines).'    ]';
    }

    /**
     * The routes are left to copy: the command does not touch routes/api.php.
     */
    private function showRoutes(string $model, string $table): void
    {
        $prefix = Str::kebab(Str::camel($table));

        $this->components->info('To add to routes/api.php:');
        $this->line(<<<PHP
            Route::prefix('{$prefix}')
                ->controller(\\App\\Http\\Controllers\\{$model}Controller::class)
                ->middleware(['rivet.auth:sanctum', 'dataValidation:{$model}'])
                ->group(function () {
                    Route::get('/', 'list');
                    Route::get('{uid}', 'show')->whereNumber('uid');
                    Route::post('/', 'add');
                    Route::put('{uid}', 'edit')->whereNumber('uid');
                    Route::delete('{uid}', 'remove')->whereNumber('uid');
                });
            PHP);
    }
}
