<?php

namespace Rivet\Tests\Feature\Console;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Rivet\Tests\TestCase;

/**
 * Generates a CRUD from the crud_gen_articles fixture table.
 */
class MakeCrudCommandTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $generatedPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->generatedPaths as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_generates_a_belongs_to_relation_from_the_foreign_key(): void
    {
        $this->artisan(
            'rivet:make:crud', ['table' => 'crud_gen_articles', '--force' => true]
        )->assertSuccessful();

        $model = $this->readGenerated('app/Data/Models/CrudGenArticle.php');

        $this->assertStringContainsString('public function author():', $model);
        $this->assertStringContainsString(
            'return $this->belongsTo(User::class);', $model
        );
    }

    public function test_prefills_filters_from_columns_and_relations(): void
    {
        $this->artisan(
            'rivet:make:crud', ['table' => 'crud_gen_articles', '--force' => true]
        )->assertSuccessful();

        $repository = $this->readGenerated(
            'app/Data/Repositories/CrudGenArticleRepository.php'
        );

        $this->assertStringContainsString("'title' => 'title'", $repository);
        $this->assertStringContainsString(
            "'author' => 'relation.author'", $repository
        );
        $this->assertStringNotContainsString(
            "'author_id' => 'author_id'", $repository
        );
    }

    /**
     * SQLite does not keep the length of the columns created by the schema builder.
     */
    public function test_infers_unique_and_nullable_validation_rules(): void
    {
        $this->artisan(
            'rivet:make:crud', ['table' => 'crud_gen_articles', '--force' => true]
        )->assertSuccessful();

        $validator = $this->readGenerated(
            'app/Data/Validators/CrudGenArticleValidator.php'
        );

        $this->assertStringContainsString(
            "'title' => 'required|string|unique:crud_gen_articles,title,:ID:'",
            $validator
        );
        $this->assertStringContainsString("'body' => 'nullable|string'", $validator);
    }

    public function test_detects_max_length_from_raw_sql_ddl(): void
    {
        DB::statement(
            'CREATE TABLE crud_gen_raw_widgets ('.
            'id INTEGER PRIMARY KEY AUTOINCREMENT, '.
            'label VARCHAR(50) NOT NULL, '.
            'created_at DATETIME, updated_at DATETIME)'
        );

        $this->artisan(
            'rivet:make:crud', ['table' => 'crud_gen_raw_widgets', '--force' => true]
        )->assertSuccessful();

        $validator = $this->readGenerated(
            'app/Data/Validators/CrudGenRawWidgetValidator.php'
        );

        $this->assertStringContainsString(
            "'label' => 'required|string|max:50'", $validator
        );
    }

    public function test_the_migration_recreates_the_same_table(): void
    {
        Schema::create('crud_gen_posts', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('status')->default('draft');
            $table->boolean('is_pinned')->default(true);
            $table->integer('views')->default(0);
            $table->dateTime('published_at')->useCurrent();
            $table->foreignId('author_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });
        $columns = Schema::getColumns('crud_gen_posts');
        $indexes = Schema::getIndexes('crud_gen_posts');

        $this->artisan('rivet:make:crud', ['table' => 'crud_gen_posts', '--migration' => true, '--force' => true])
            ->assertSuccessful();

        foreach (['Models/CrudGenPost', 'Repositories/CrudGenPostRepository', 'Validators/CrudGenPostValidator'] as $class) {
            $this->readGenerated("app/Data/{$class}.php");
        }
        $this->readGenerated('app/Http/Controllers/CrudGenPostController.php');
        $path = File::glob(database_path('migrations/*_create_crud_gen_posts_table.php'))[0];
        $this->generatedPaths[] = $path;

        Schema::drop('crud_gen_posts');
        (require $path)->up();

        $this->assertEquals($columns, Schema::getColumns('crud_gen_posts'));
        $this->assertEquals($indexes, Schema::getIndexes('crud_gen_posts'));
    }

    private function readGenerated(string $relative_path): string
    {
        $path = base_path($relative_path);
        $this->generatedPaths[] = $path;

        $this->assertFileExists($path);

        return file_get_contents($path);
    }
}
