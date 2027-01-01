<?php

namespace Tests\Feature;

use App\Models\{Admin, Course, LessonProgress, Student, Teacher};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CourseContentOrderTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private string $url;

    public function createApplication()
    {
        $app = parent::createApplication();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('view.compiled', storage_path('framework/testing'));
        $app['config']->set('app.url', 'http://localhost');
        $app['url']->forceRootUrl('http://localhost');
        $app->instance('env', 'testing');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([LaravelLocalizationRedirectFilter::class, LocaleSessionRedirect::class]);
        config(['semester.starts_at' => now()->subDay()->toDateTimeString()]);
        $teacher = Teacher::create(['name' => 'Teacher', 'password' => 'password']);
        $this->course = $teacher->courses()->create([
            'title_ar' => 'Course', 'is_free' => true, 'is_published' => true, 'sequential_videos' => true,
        ]);
        $this->url = route('admin.courses.content.reorder', $this->course->id);
    }

    public function test_reordering_is_shared_by_all_views_api_and_sequential_unlocking(): void
    {
        $first = $this->course->units()->create(['title_ar' => 'First unit', 'order_index' => 5]);
        $second = $this->course->units()->create(['title_ar' => 'Second unit', 'order_index' => 5]);
        $other = $first->lessons()->create(['title_ar' => 'Other lesson', 'order_index' => 7]);
        $video = $second->lessons()->create(['title_ar' => 'Video lesson', 'order_index' => 2]);
        $pdf = $second->lessons()->create(['title_ar' => 'PDF lesson', 'order_index' => 9, 'lesson_type' => 'pdf']);
        $student = Student::create(['name' => 'Student', 'password' => 'password']);
        $progress = LessonProgress::create([
            'student_id' => $student->id, 'lesson_id' => $pdf->id, 'is_completed' => true,
        ]);

        // Duplicate unit positions must still group lessons by unit in the same order as the UI.
        $this->assertSame([$video->id, $pdf->id], $this->course->sequentialLockedLessonIds(null)->all());
        $this->actingAs(Admin::firstOrFail(), 'admin');
        $this->putJson($this->url, [
            'previous_order' => "$first->id,$second->id", 'ids' => [(string) $second->id, (string) $first->id],
        ])->assertNoContent();
        $this->putJson($this->url, [
            'unit_id' => $second->id, 'previous_order' => "$video->id,$pdf->id", 'ids' => [$pdf->id, $video->id],
        ])->assertNoContent();

        $this->assertSame([1, 2], $this->course->units()->pluck('order_index')->all());
        $this->assertSame([1, 2], $second->lessons()->pluck('order_index')->all());
        $this->assertSame(7, $other->fresh()->order_index);
        $this->assertTrue($progress->fresh()->is_completed);
        $this->assertSame([$other->id], $this->course->sequentialLockedLessonIds($student->id)->all());

        $titles = ['Second unit', 'PDF lesson', 'Video lesson', 'First unit', 'Other lesson'];
        $this->get(route('admin.courses.show', $this->course->id))->assertOk()
            ->assertSee('course-order.js')->assertSeeTextInOrder($titles);
        $this->getJson(route('admin.courses.exam-structure', $this->course->id))->assertOk()
            ->assertJsonPath('units.0.id', $second->id)->assertJsonPath('units.0.lessons.0.id', $pdf->id);
        $this->actingAs($this->course->teacher, 'teacher');
        $this->get(route('teacher.courses.show', $this->course->id))->assertOk()->assertSeeTextInOrder($titles);
        $this->get(route('courses.show', $this->course->id))->assertOk()->assertSeeTextInOrder($titles);

        Sanctum::actingAs($student);
        $url = '/api/v1/student/courses/'.$this->course->id;
        foreach ([$url, $url.'/units'] as $endpoint) {
            $this->getJson($endpoint)->assertOk()
                ->assertJsonPath('data.units.0.id', $second->id)
                ->assertJsonPath('data.units.0.order_index', 1)
                ->assertJsonPath('data.units.0.lessons.0.id', $pdf->id)
                ->assertJsonPath('data.units.0.lessons.1.id', $video->id)
                ->assertJsonPath('data.units.0.lessons.1.order_index', 2)
                ->assertJsonPath('data.units.1.id', $first->id);
        }
        $this->getJson($url.'/units')->assertJsonPath('data.units.0.lessons.1.is_locked_by_sequence', false)
            ->assertJsonPath('data.units.1.lessons.0.is_locked_by_sequence', true);
        $this->getJson('/api/v1/student/lessons/'.$other->id)->assertForbidden();
        $this->getJson('/api/v1/student/lessons/'.$video->id)->assertOk();
    }

    public function test_scope_membership_and_stale_order_are_checked_before_any_changes(): void
    {
        $this->actingAs(Admin::firstOrFail(), 'admin');
        $first = $this->course->units()->create(['title_ar' => 'One']);
        $second = $this->course->units()->create(['title_ar' => 'Two']);
        $third = $this->course->units()->create(['title_ar' => 'Three']);
        $foreign = $this->course->replicate();
        $foreign->save();
        $outside = $foreign->units()->create(['title_ar' => 'Outside']);
        $previous = "$first->id,$second->id,$third->id";
        foreach ([
            [$second->id, $first->id],
            [$second->id, $first->id, $second->id],
            [$second->id, $first->id, $outside->id],
        ] as $invalid) {
            $this->putJson($this->url, ['ids' => $invalid, 'previous_order' => $previous])->assertUnprocessable();
        }
        $this->assertSame([0, 0, 0], $this->course->units()->pluck('order_index')->all());
        $this->assertSame(0, $outside->fresh()->order_index);

        $a = $first->lessons()->create(['title_ar' => 'A']);
        $b = $first->lessons()->create(['title_ar' => 'B']);
        $c = $second->lessons()->create(['title_ar' => 'C']);
        $payload = ['previous_order' => "$a->id,$b->id", 'ids' => [$b->id, $a->id]];
        $this->putJson($this->url, ['unit_id' => $outside->id] + $payload)->assertNotFound();
        $this->putJson($this->url, ['unit_id' => $first->id, 'ids' => [$c->id, $a->id]] + $payload)
            ->assertUnprocessable();
        $this->assertSame([0, 0], $first->lessons()->pluck('order_index')->all());
        $this->assertSame(0, $c->fresh()->order_index);

        $this->putJson($this->url, ['ids' => [$third->id, $second->id, $first->id], 'previous_order' => $previous])
            ->assertNoContent();
        $this->putJson($this->url, ['ids' => [$second->id, $third->id, $first->id], 'previous_order' => $previous])
            ->assertStatus(409);
        $this->assertSame([$third->id, $second->id, $first->id], $this->course->units()->pluck('id')->all());
    }

    public function test_single_unit_supports_lesson_reordering_and_detects_new_content(): void
    {
        $this->actingAs(Admin::firstOrFail(), 'admin');
        $page = route('admin.courses.show', $this->course->id);
        $unit = $this->course->units()->create(['title_ar' => 'Only unit', 'order_index' => 9]);
        $a = $unit->lessons()->create(['title_ar' => 'A', 'order_index' => 3]);
        $this->get($page)->assertOk()->assertDontSee('course-order.js');

        $b = $unit->lessons()->create(['title_ar' => 'B', 'order_index' => 4]);
        $this->get($page)->assertOk()->assertSee('lesson-handle')->assertDontSee('unit-handle');
        $payload = ['unit_id' => $unit->id, 'previous_order' => "$a->id,$b->id", 'ids' => [$b->id, $a->id]];
        $this->post(route('admin.courses.lessons.store', $unit->id), [
            'title_ar' => 'C', 'lesson_type' => 'video', 'video_url' => 'https://example.com/video',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->putJson($this->url, $payload)->assertStatus(409);
        $this->assertSame([3, 4, 5], $unit->lessons()->pluck('order_index')->all());

        $this->post(route('admin.courses.units.store', $this->course->id), [
            'title_ar' => 'New unit', 'order_index' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([9, 10], $this->course->units()->pluck('order_index')->all());
    }

    public function test_teacher_reorders_own_course_and_the_order_is_shared_everywhere(): void
    {
        $first = $this->course->units()->create(['title_ar' => 'First unit', 'order_index' => 1]);
        $second = $this->course->units()->create(['title_ar' => 'Second unit', 'order_index' => 2]);
        $a = $second->lessons()->create(['title_ar' => 'Lesson A', 'order_index' => 1]);
        $b = $second->lessons()->create(['title_ar' => 'Lesson B', 'order_index' => 2]);
        $teacherUrl = route('teacher.courses.content.reorder', $this->course->id);
        $page = route('teacher.courses.show', $this->course->id);

        $this->actingAs($this->course->teacher, 'teacher');
        $this->get($page)->assertOk()->assertSee('course-order.js')->assertSee($teacherUrl)
            ->assertSee('unit-handle')->assertSee('lesson-handle');
        $this->putJson($teacherUrl, [
            'previous_order' => "$first->id,$second->id", 'ids' => [$second->id, $first->id],
        ])->assertNoContent();
        $this->putJson($teacherUrl, [
            'unit_id' => $second->id, 'previous_order' => "$a->id,$b->id", 'ids' => [$b->id, $a->id],
        ])->assertNoContent();
        // A stale tab cannot overwrite the saved order.
        $this->putJson($teacherUrl, [
            'unit_id' => $second->id, 'previous_order' => "$a->id,$b->id", 'ids' => [$b->id, $a->id],
        ])->assertStatus(409);

        $titles = ['Second unit', 'Lesson B', 'Lesson A', 'First unit'];
        $this->get($page)->assertOk()->assertSeeTextInOrder($titles);
        $this->get(route('courses.show', $this->course->id))->assertOk()->assertSeeTextInOrder($titles);
        $this->actingAs(Admin::firstOrFail(), 'admin');
        $this->get(route('admin.courses.show', $this->course->id))->assertOk()->assertSeeTextInOrder($titles);
        Sanctum::actingAs(Student::create(['name' => 'Student', 'password' => 'password']));
        $this->getJson('/api/v1/student/courses/'.$this->course->id)->assertOk()
            ->assertJsonPath('data.units.0.id', $second->id)
            ->assertJsonPath('data.units.0.lessons.0.id', $b->id)
            ->assertJsonPath('data.units.1.id', $first->id);
    }

    public function test_teacher_cannot_reorder_another_teachers_course(): void
    {
        $a = $this->course->units()->create(['title_ar' => 'A']);
        $b = $this->course->units()->create(['title_ar' => 'B']);
        $x = $a->lessons()->create(['title_ar' => 'X']);
        $y = $a->lessons()->create(['title_ar' => 'Y']);
        $teacherUrl = route('teacher.courses.content.reorder', $this->course->id);
        $payloads = [
            ['previous_order' => "$a->id,$b->id", 'ids' => [$b->id, $a->id]],
            ['unit_id' => $a->id, 'previous_order' => "$x->id,$y->id", 'ids' => [$y->id, $x->id]],
        ];

        foreach ($payloads as $payload) {
            // The teacher guard sends guests to its login page.
            $this->putJson($teacherUrl, $payload)->assertRedirect();
        }
        $this->actingAs(Teacher::create(['name' => 'Other', 'password' => 'password']), 'teacher');
        foreach ($payloads as $payload) {
            $this->putJson($teacherUrl, $payload)->assertForbidden();
        }
        $this->assertSame([0, 0], $this->course->units()->pluck('order_index')->all());
        $this->assertSame([0, 0], $a->lessons()->pluck('order_index')->all());

        // Without anything to reorder the page loads no ordering assets.
        $this->actingAs($this->course->teacher, 'teacher');
        $b->delete();
        $y->delete();
        $this->get(route('teacher.courses.show', $this->course->id))->assertOk()->assertDontSee('course-order.js');
    }

    public function test_reordering_requires_admin_content_edit_permission(): void
    {
        $a = $this->course->units()->create(['title_ar' => 'A']);
        $b = $this->course->units()->create(['title_ar' => 'B']);
        $payload = ['previous_order' => "$a->id,$b->id", 'ids' => [$b->id, $a->id]];
        $this->actingAs($this->course->teacher, 'teacher');
        $this->putJson($this->url, $payload)->assertUnauthorized();
        $admin = Admin::create(['name' => 'Viewer', 'username' => 'viewer', 'password' => 'password']);
        $admin->givePermissionTo(Permission::findOrCreate('course-table', 'admin'));
        $this->actingAs($admin, 'admin');
        $this->get(route('admin.courses.show', $this->course->id))->assertOk()->assertDontSee('course-order.js');
        $this->putJson($this->url, $payload)->assertForbidden();
        $this->assertSame([0, 0], $this->course->units()->pluck('order_index')->all());
        $admin->givePermissionTo(Permission::findOrCreate('course-content-edit', 'admin'));
        $this->putJson($this->url, $payload)->assertNoContent();
    }
}
