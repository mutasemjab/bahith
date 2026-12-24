<?php

namespace Tests\Feature;

use App\Models\{Admin, Announcement, ClassSchedule, Course, EducationalNote, Enrollment, Exam, ExamAttempt, ExamSchedule, GameLink, Lesson, LessonProgress, Material, PreviousYearExam, Question, QuestionBank, QuestionOption, SchoolClass, Student, StudentAnswer, Teacher, Unit, WeeklyPlanner, Worksheet};
use App\Services\StatsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

class CurrentSemesterTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $teacher;
    private SchoolClass $schoolClass;
    private Student $student;

    public function createApplication()
    {
        $app = parent::createApplication();
        // These regression tests must never migrate the developer's database.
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
        config(['semester.starts_at' => '2026-12-20 00:00:00']);
        $this->travelTo(Carbon::parse('2026-12-23 12:00:00'));
        $this->schoolClass = SchoolClass::create(['name' => 'Test class']);
        $this->teacher = Teacher::forceCreate([
            'name' => 'Existing teacher', 'password' => 'password',
            'created_at' => '2026-01-01 00:00:00',
        ]);
        $this->student = Student::forceCreate([
            'name' => 'Existing student', 'password' => 'password',
            'class_id' => $this->schoolClass->id, 'created_at' => '2026-01-01 00:00:00',
        ]);
    }

    public static function contentTypes(): array
    {
        return [
            'courses' => [Course::class, 'courses', true, true],
            'exams' => [Exam::class, 'exams', true, true],
            'worksheets' => [Worksheet::class, 'worksheets', true, true],
            'previous years' => [PreviousYearExam::class, 'previous-year-exams', true, true],
            'question banks' => [QuestionBank::class, 'question-banks', true, true],
            'games' => [GameLink::class, 'game-links', true, true],
            'announcements' => [Announcement::class, 'announcements', true, true],
            'daily planner' => [EducationalNote::class, 'educational-notes', true, false],
            'weekly planner' => [WeeklyPlanner::class, 'weekly-planner', false, false],
            'class schedule' => [ClassSchedule::class, 'class-schedule', false, false],
            'exam schedule' => [ExamSchedule::class, 'exam-schedule', false, false],
        ];
    }

    /** @dataProvider contentTypes */
    public function test_cutoff_applies_to_lists_details_counts_and_changed_configuration(
        string $model, string $endpoint, bool $paginated, bool $hasDetails
    ): void {
        $old = $this->content($model, '2026-12-19 23:59:59');
        $boundary = $this->content($model, '2026-12-20 00:00:00');
        $later = $this->content($model, '2026-12-21 12:00:00');

        // Editing an old record must not make it current.
        $old->touch();
        $this->assertSame([$boundary->id, $later->id], $model::orderBy('id')->pluck('id')->all());
        $this->assertNull($model::find($old->id));
        $this->assertNull((new $model)->resolveRouteBinding($old->id));
        $this->assertDatabaseHas($old->getTable(), ['id' => $old->id, 'created_at' => '2026-12-19 23:59:59']);

        Sanctum::actingAs($this->student);
        $response = $this->getJson('/api/v1/student/'.$endpoint)->assertOk();
        if ($paginated) {
            $response->assertJsonPath('pagination.total', 2);
            $this->assertEqualsCanonicalizing([$boundary->id, $later->id], array_column($response->json('data'), 'id'));
        } else {
            $response->assertJsonPath('data.id', $later->id);
        }
        if ($hasDetails) {
            $this->getJson('/api/v1/student/'.$endpoint.'/'.$old->id)->assertNotFound();
            $this->getJson('/api/v1/student/'.$endpoint.'/'.$boundary->id)
                ->assertOk()->assertJsonPath('data.id', $boundary->id);
        }

        config(['semester.starts_at' => '2026-12-21 00:00:00']);
        $this->assertSame([$later->id], $model::pluck('id')->all());
        config(['semester.starts_at' => '2026-12-01 00:00:00']);
        $this->assertSame(3, $model::count());
        $this->assertNotNull(Teacher::find($this->teacher->id));
        $this->assertNotNull(Student::find($this->student->id));
    }

    public function test_dependent_content_and_student_history_follow_the_parent_semester(): void
    {
        $oldCourse = $this->content(Course::class, '2026-12-19 23:59:59');
        $course = $this->content(Course::class, '2026-12-20 00:00:00');
        $oldExam = $this->content(Exam::class, '2026-12-19 23:59:59');
        $exam = $this->content(Exam::class, '2026-12-20 00:00:00');
        $newExamInOldCourse = $this->content(Exam::class, '2026-12-21 00:00:00', ['course_id' => $oldCourse->id]);
        $this->assertNull(Exam::find($newExamInOldCourse->id));

        $hidden = $this->dependentContent($oldCourse, $oldExam);
        $visible = $this->dependentContent($course, $exam);
        foreach ($hidden as $key => $record) {
            $this->assertNull($record::find($record->id), $key);
            $this->assertNotNull($record::find($visible[$key]->id), $key);
            $this->assertDatabaseHas($record->getTable(), ['id' => $record->id]);
        }

        $teacher = $this->teacher->fresh()->load('courses')->loadCount('courses');
        $this->assertSame([$course->id], $teacher->courses->pluck('id')->all());
        $this->assertSame(1, $teacher->courses_count);
        $stats = app(StatsService::class)->studentStats($this->student->id);
        $this->assertSame(1, $stats['enrolled_courses']);
        $this->assertSame(1, $stats['exam_attempts']);

        Sanctum::actingAs($this->student);
        $this->getJson('/api/v1/student/my-courses')->assertOk()
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.course.id', $course->id);
        $this->getJson('/api/v1/student/my-exams')->assertOk()
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.exam.id', $exam->id);
        $this->getJson('/api/v1/student/lessons/'.$hidden['lesson']->id)->assertNotFound();
        $this->getJson('/api/v1/student/units/'.$hidden['unit']->id.'/exams')->assertNotFound();
        $this->getJson('/api/v1/student/courses/'.$oldCourse->id.'/units')->assertNotFound();
        $this->getJson('/api/v1/student/lessons/'.$visible['lesson']->id)->assertOk();
        $this->getJson('/api/v1/student/exams/'.$newExamInOldCourse->id)->assertNotFound();
        $this->postJson('/api/v1/student/exams/'.$oldExam->id.'/start')->assertNotFound();

        $hidden['attempt']->update(['status' => 'in_progress']);
        $this->postJson('/api/v1/student/attempts/'.$hidden['attempt']->id.'/submit', ['answers' => []])->assertNotFound();
    }

    public function test_admin_teacher_and_public_pages_hide_old_content(): void
    {
        $old = $this->content(Worksheet::class, '2026-12-19 23:59:59');
        $current = $this->content(Worksheet::class, '2026-12-20 00:00:00');
        $oldCourse = $this->content(Course::class, '2026-12-19 23:59:59');
        $this->followingRedirects();

        $this->actingAs(Admin::firstOrFail(), 'admin');
        $this->get(route('admin.worksheets.index'))->assertOk()
            ->assertViewHas('worksheets', fn ($items) => $items->pluck('id')->all() === [$current->id]);
        $this->get(route('admin.worksheets.edit', $old->id))->assertNotFound();
        $this->get(route('admin.courses.show', $oldCourse->id))->assertNotFound();

        $this->actingAs($this->teacher, 'teacher');
        $this->get(route('teacher.worksheets.index'))->assertOk()
            ->assertViewHas('worksheets', fn ($items) => $items->pluck('id')->all() === [$current->id]);
        $this->get(route('teacher.worksheets.edit', $old->id))->assertNotFound();
        $this->get(route('teacher.courses.show', $oldCourse->id))->assertNotFound();
        $this->get(route('courses.show', $oldCourse->id))->assertNotFound();
    }

    /** @dataProvider contentTypes */
    public function test_exempt_classes_keep_old_content_visible(string $model): void
    {
        $otherClass = SchoolClass::create(['name' => 'Other class']);
        $old = $this->content($model, '2026-12-19 23:59:59');
        $otherOld = $this->content($model, '2026-12-19 23:59:59', ['class_id' => $otherClass->id]);
        if (method_exists($otherOld, 'classes')) {
            $otherOld->classes()->sync([$otherClass->id]);
            // Exempt only through the pivot, with a non-exempt main class.
            $pivotOnly = $this->content($model, '2026-12-19 23:59:59', ['class_id' => $otherClass->id]);
        }

        config(['semester.exempt_class_ids' => [$this->schoolClass->id]]);
        $expected = isset($pivotOnly) ? [$old->id, $pivotOnly->id] : [$old->id];
        $this->assertSame($expected, $model::orderBy('id')->pluck('id')->all());
        $this->assertNull($model::find($otherOld->id));
    }

    public function test_dependent_content_follows_an_exempt_course(): void
    {
        $oldCourse = $this->content(Course::class, '2026-12-19 23:59:59');
        $oldExam = $this->content(Exam::class, '2026-12-19 23:59:59');
        $records = $this->dependentContent($oldCourse, $oldExam);

        config(['semester.exempt_class_ids' => [$this->schoolClass->id]]);
        foreach ($records as $key => $record) {
            $this->assertNotNull($record::find($record->id), $key);
        }
    }

    public static function scheduleTypes(): array
    {
        return [
            [ClassSchedule::class, 'class-schedules', 'class-schedule', 'classSchedule'],
            [ExamSchedule::class, 'exam-schedules', 'exam-schedule', 'examSchedule'],
        ];
    }

    /** @dataProvider scheduleTypes */
    public function test_new_schedules_can_be_added_without_overwriting_history(
        string $model, string $route, string $endpoint, string $relation
    ): void {
        $old = $this->content($model, '2026-12-19 23:59:59');
        Sanctum::actingAs($this->student);
        $this->getJson('/api/v1/student/'.$endpoint)->assertOk()->assertJsonPath('data', null);
        $this->actingAs(Admin::firstOrFail(), 'admin');
        // Omit the image to exercise validation without writing upload files.
        $this->postJson(route('admin.'.$route.'.store'), ['class_id' => $this->schoolClass->id])
            ->assertUnprocessable()->assertJsonValidationErrors('image')->assertJsonMissingValidationErrors('class_id');

        $current = $this->content($model, '2026-12-20 00:00:00');
        $this->postJson(route('admin.'.$route.'.store'), ['class_id' => $this->schoolClass->id])
            ->assertUnprocessable()->assertJsonValidationErrors('class_id');
        $this->putJson(route('admin.'.$route.'.update', $current->id), ['class_id' => $this->schoolClass->id])
            ->assertRedirect();

        $this->assertSame(2, DB::table($old->getTable())->count());
        Sanctum::actingAs($this->student);
        $this->getJson('/api/v1/student/'.$endpoint)->assertOk()->assertJsonPath('data.id', $current->id);

        // Moving the cutoff backwards still chooses the newest schedule.
        config(['semester.starts_at' => '2026-12-01 00:00:00']);
        $this->getJson('/api/v1/student/'.$endpoint)->assertOk()->assertJsonPath('data.id', $current->id);
        $this->assertSame($current->id, $this->schoolClass->fresh()->{$relation}->id);
    }

    private function content(string $model, string $createdAt, array $overrides = []): Model
    {
        $titles = ['title_ar' => 'Test content', 'title_en' => 'Test content'];
        $attributes = match ($model) {
            Course::class, Exam::class => $titles + ['is_published' => true, 'teacher_id' => $this->teacher->id],
            Worksheet::class, PreviousYearExam::class, QuestionBank::class => $titles + [
                'pdf_file' => 'test.pdf', 'teacher_id' => $this->teacher->id,
            ],
            GameLink::class => $titles + ['url' => 'https://example.com/game'],
            Announcement::class => ['title' => 'Announcement', 'body' => 'Test', 'published_at' => now()],
            EducationalNote::class => ['title' => 'Daily note', 'type' => 'lesson', 'date' => '2026-12-22'],
            WeeklyPlanner::class => [
                'image' => 'test.png', 'start_date' => substr($createdAt, 0, 10), 'end_date' => '2026-12-29',
            ],
            ClassSchedule::class, ExamSchedule::class => ['image' => 'test.png'],
        };
        if ($model === PreviousYearExam::class) {
            $attributes['year'] = 2025;
        }

        $record = $model::forceCreate(array_merge($attributes, [
            'class_id' => $this->schoolClass->id, 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ], $overrides));
        if (method_exists($record, 'classes')) {
            $record->classes()->attach($this->schoolClass->id);
        }

        return $record;
    }

    private function dependentContent(Course $course, Exam $exam): array
    {
        $unit = Unit::create(['course_id' => $course->id, 'title_ar' => 'Unit', 'is_published' => true]);
        $lesson = Lesson::create(['unit_id' => $unit->id, 'title_ar' => 'Lesson', 'is_published' => true, 'is_free' => true]);
        $material = Material::create(['unit_id' => $unit->id, 'title_ar' => 'Material']);
        $enrollment = Enrollment::create(['course_id' => $course->id, 'student_id' => $this->student->id]);
        $progress = LessonProgress::create(['lesson_id' => $lesson->id, 'student_id' => $this->student->id]);
        $question = Question::create(['exam_id' => $exam->id, 'question_ar' => 'Question']);
        $option = QuestionOption::create(['question_id' => $question->id, 'option_text_ar' => 'Option']);
        $attempt = ExamAttempt::create([
            'exam_id' => $exam->id, 'student_id' => $this->student->id, 'status' => 'submitted',
        ]);
        $answer = StudentAnswer::create(['attempt_id' => $attempt->id, 'question_id' => $question->id]);

        return compact('unit', 'lesson', 'material', 'enrollment', 'progress', 'question', 'option', 'attempt', 'answer');
    }
}
