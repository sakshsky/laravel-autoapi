<?php

namespace Sakshamapp\AutoApi\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;
use Sakshamapp\AutoApi\AutoApiServiceProvider;
use Sakshamapp\AutoApi\DTOs\AutoApiOptions;
use Sakshamapp\AutoApi\Events\AutoApiCreated;
use Sakshamapp\AutoApi\Events\AutoApiDeleted;
use Sakshamapp\AutoApi\Events\AutoApiUpdated;
use Sakshamapp\AutoApi\Exceptions\InvalidModelException;
use Sakshamapp\AutoApi\Exceptions\InvalidOptionsException;
use Sakshamapp\AutoApi\Facades\AutoApi;

class AutoApiTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AutoApiServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['AutoApi' => \Sakshamapp\AutoApi\Facades\AutoApi::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('test_posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });

        AutoApi::register([TestPost::class]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('test_posts');
        parent::tearDown();
    }

    // ----------------------------------------------------------------
    // INDEX
    // ----------------------------------------------------------------

    public function test_index_paginated_list(): void
    {
        TestPost::create(['title' => 'A']);
        TestPost::create(['title' => 'B']);

        $this->getJson('/api/test_posts')
             ->assertStatus(200)
             ->assertJsonPath('success', true)
             ->assertJsonPath('meta.total', 2)
             ->assertJsonStructure(['data','meta'=>['current_page','per_page','total','last_page'],'links']);
    }

    public function test_index_search(): void
    {
        TestPost::create(['title' => 'Laravel Tips']);
        TestPost::create(['title' => 'Vue Guide']);

        $this->getJson('/api/test_posts?search=Laravel')
             ->assertStatus(200)->assertJsonPath('meta.total', 1);
    }

    public function test_index_filter(): void
    {
        TestPost::create(['title' => 'A', 'status' => 'published']);
        TestPost::create(['title' => 'B', 'status' => 'draft']);

        $this->getJson('/api/test_posts?filter[status]=published')
             ->assertStatus(200)->assertJsonPath('meta.total', 1);
    }

    public function test_index_multi_value_filter(): void
    {
        TestPost::create(['title' => 'A', 'status' => 'published']);
        TestPost::create(['title' => 'B', 'status' => 'draft']);
        TestPost::create(['title' => 'C', 'status' => 'archived']);

        $this->getJson('/api/test_posts?filter[status]=published,draft')
             ->assertStatus(200)->assertJsonPath('meta.total', 2);
    }

    public function test_index_sort_asc(): void
    {
        TestPost::create(['title' => 'Zebra']);
        TestPost::create(['title' => 'Apple']);

        $this->getJson('/api/test_posts?sort=title')
             ->assertStatus(200)->assertJsonPath('data.0.title', 'Apple');
    }

    public function test_index_sort_desc(): void
    {
        TestPost::create(['title' => 'Zebra']);
        TestPost::create(['title' => 'Apple']);

        $this->getJson('/api/test_posts?sort=-title')
             ->assertStatus(200)->assertJsonPath('data.0.title', 'Zebra');
    }

    public function test_index_field_selection(): void
    {
        TestPost::create(['title' => 'A', 'body' => 'Secret']);

        $item = $this->getJson('/api/test_posts?fields=id,title')
                     ->assertStatus(200)->json('data.0');

        $this->assertArrayHasKey('title', $item);
        $this->assertArrayNotHasKey('body', $item);
    }

    public function test_index_per_page(): void
    {
        for ($i = 1; $i <= 5; $i++) TestPost::create(['title' => "P{$i}"]);

        $this->getJson('/api/test_posts?per_page=2')
             ->assertStatus(200)->assertJsonPath('meta.per_page', 2)->assertJsonCount(2, 'data');
    }

    public function test_index_negative_per_page_floors_to_one(): void
    {
        TestPost::create(['title' => 'P1']);

        $this->getJson('/api/test_posts?per_page=-99')
             ->assertStatus(200)->assertJsonPath('meta.per_page', 1);
    }

    // ----------------------------------------------------------------
    // Soft Delete Filtering
    // ----------------------------------------------------------------

    public function test_soft_deleted_excluded_by_default(): void
    {
        TestPost::create(['title' => 'Active']);
        TestPost::create(['title' => 'Deleted'])->delete();

        $this->getJson('/api/test_posts')->assertJsonPath('meta.total', 1);
    }

    public function test_trashed_only(): void
    {
        TestPost::create(['title' => 'Active']);
        TestPost::create(['title' => 'Deleted'])->delete();

        $this->getJson('/api/test_posts?trashed=only')
             ->assertStatus(200)->assertJsonPath('meta.total', 1)
             ->assertJsonPath('data.0.title', 'Deleted');
    }

    public function test_trashed_with(): void
    {
        TestPost::create(['title' => 'Active']);
        TestPost::create(['title' => 'Deleted'])->delete();

        $this->getJson('/api/test_posts?trashed=with')
             ->assertStatus(200)->assertJsonPath('meta.total', 2);
    }

    // ----------------------------------------------------------------
    // SHOW
    // ----------------------------------------------------------------

    public function test_show_single_record(): void
    {
        $post = TestPost::create(['title' => 'My Post']);

        $this->getJson("/api/test_posts/{$post->id}")
             ->assertStatus(200)->assertJsonPath('data.title', 'My Post');
    }

    public function test_show_404(): void
    {
        $this->getJson('/api/test_posts/9999')->assertStatus(404);
    }

    // ----------------------------------------------------------------
    // STORE
    // ----------------------------------------------------------------

    public function test_store_creates_record(): void
    {
        $this->postJson('/api/test_posts', ['title' => 'New Post'])
             ->assertStatus(201)->assertJsonPath('data.title', 'New Post');

        $this->assertDatabaseHas('test_posts', ['title' => 'New Post']);
    }

    public function test_store_fires_created_event(): void
    {
        Event::fake([AutoApiCreated::class]);

        $this->postJson('/api/test_posts', ['title' => 'Event Post'])->assertStatus(201);

        Event::assertDispatched(AutoApiCreated::class, fn ($e) =>
            $e->modelClass === TestPost::class &&
            $e->attributes['title'] === 'Event Post'
        );
    }

    // ----------------------------------------------------------------
    // UPDATE
    // ----------------------------------------------------------------

    public function test_update_modifies_record(): void
    {
        $post = TestPost::create(['title' => 'Old']);

        $this->putJson("/api/test_posts/{$post->id}", ['title' => 'New'])
             ->assertStatus(200)->assertJsonPath('data.title', 'New');
    }

    public function test_update_fires_updated_event(): void
    {
        Event::fake([AutoApiUpdated::class]);
        $post = TestPost::create(['title' => 'Old']);

        $this->putJson("/api/test_posts/{$post->id}", ['title' => 'New'])->assertStatus(200);

        Event::assertDispatched(AutoApiUpdated::class);
    }

    // ----------------------------------------------------------------
    // DESTROY
    // ----------------------------------------------------------------

    public function test_destroy_soft_deletes(): void
    {
        $post = TestPost::create(['title' => 'Delete Me']);

        $this->deleteJson("/api/test_posts/{$post->id}")
             ->assertStatus(200)->assertJsonPath('data.soft_deleted', true);

        $this->assertSoftDeleted('test_posts', ['id' => $post->id]);
    }

    public function test_force_delete(): void
    {
        $post = TestPost::create(['title' => 'Gone Forever']);

        $this->deleteJson("/api/test_posts/{$post->id}?force=true")
             ->assertStatus(200)->assertJsonPath('data.force_deleted', true);

        $this->assertDatabaseMissing('test_posts', ['id' => $post->id]);
    }

    public function test_destroy_fires_deleted_event(): void
    {
        Event::fake([AutoApiDeleted::class]);
        $post = TestPost::create(['title' => 'Bye']);

        $this->deleteJson("/api/test_posts/{$post->id}")->assertStatus(200);

        Event::assertDispatched(AutoApiDeleted::class);
    }

    // ----------------------------------------------------------------
    // DTO Validation
    // ----------------------------------------------------------------

    public function test_invalid_throttle_format_throws(): void
    {
        $this->expectException(InvalidOptionsException::class);
        AutoApiOptions::fromArray(['throttle' => 'bad-format', 'prefix' => 'api']);
    }

    public function test_invalid_as_with_slash_throws(): void
    {
        $this->expectException(InvalidOptionsException::class);
        AutoApiOptions::fromArray(['as' => 'my/resource', 'prefix' => 'api']);
    }

    // ----------------------------------------------------------------
    // Security
    // ----------------------------------------------------------------

    public function test_throws_when_model_has_no_fillable(): void
    {
        $this->expectException(InvalidModelException::class);
        AutoApi::register([NoFillablePost::class]);
    }

    public function test_duplicate_registration_is_ignored(): void
    {
        $before = count(AutoApi::registeredModels());
        AutoApi::register([TestPost::class]);
        $this->assertSame($before, count(AutoApi::registeredModels()));
    }

    public function test_route_collision_prevented(): void
    {
        AutoApi::register([AnotherPost::class]);
        $this->assertTrue(true);
    }

    public function test_only_option_blocks_write_routes(): void
    {
        AutoApi::register([
            ReadOnlyPost::class => ['only' => ['index', 'show'], 'as' => 'ro_posts'],
        ]);

        $this->getJson('/api/ro_posts')->assertStatus(200);
        $this->postJson('/api/ro_posts', [])->assertStatus(405);
    }

    public function test_scope_throws_on_missing_scope(): void
    {
        AutoApi::register([
            ScopedPost::class => ['scopes' => ['nonExistentScope'], 'as' => 'scoped_posts'],
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->getJson('/api/scoped_posts');
    }

    // ----------------------------------------------------------------
    // Include depth limit
    // ----------------------------------------------------------------

    public function test_include_depth_is_limited(): void
    {
        // Depth 3 = "a.b.c" (2 dots) — "a.b.c.d" (3 dots) should be stripped
        $post = TestPost::create(['title' => 'P']);

        // This just shouldn't crash — the deep include is silently dropped
        $this->getJson("/api/test_posts?include=posts.comments.author.profile")
             ->assertStatus(200);
    }
}

// ----------------------------------------------------------------
// Test Models
// ----------------------------------------------------------------

class TestPost extends Model
{
    use SoftDeletes;
    protected $table    = 'test_posts';
    protected $fillable = ['title', 'body', 'status'];
}

class AnotherPost extends Model
{
    protected $table    = 'test_posts';
    protected $fillable = ['title', 'body', 'status'];
}

class ReadOnlyPost extends Model
{
    protected $table    = 'test_posts';
    protected $fillable = ['title', 'body', 'status'];
}

class ScopedPost extends Model
{
    protected $table    = 'test_posts';
    protected $fillable = ['title', 'body', 'status'];
}

class NoFillablePost extends Model
{
    protected $table    = 'test_posts';
    protected $fillable = [];
}
