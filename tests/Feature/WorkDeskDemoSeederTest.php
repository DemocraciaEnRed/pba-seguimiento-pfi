<?php

namespace Tests\Feature;

use App\Comment;
use App\Goal;
use App\GoalPeriod;
use App\Report;
use App\Services\Indicators\MeasurementMode;
use App\Services\Indicators\PeriodState;
use App\Services\Workspace\WorkDesk;
use App\User;
use Database\Seeders\WorkDeskDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class WorkDeskDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_fills_every_work_desk_section_for_each_profile(): void
    {
        $this->withoutVite();
        $this->seed(WorkDeskDemoSeeder::class);
        $workDesk = app(WorkDesk::class);
        $person = fn (string $key): User => User::query()->where('email', WorkDeskDemoSeeder::PEOPLE[$key]['email'])->firstOrFail();

        $this->assertSame(['goals' => 0, 'action' => 0, 'waiting' => 0, 'administration' => 4, 'alerts' => 4], $workDesk->summary($person('admin')));
        $this->assertSame(['goals' => 5, 'action' => 12, 'waiting' => 6, 'administration' => null, 'alerts' => null], $workDesk->summary($person('rosa')));
        $this->assertSame(['goals' => 5, 'action' => 2, 'waiting' => 4, 'administration' => null, 'alerts' => null], $workDesk->summary($person('raul')));
        $this->assertSame(['goals' => 5, 'action' => 1, 'waiting' => 11, 'administration' => null, 'alerts' => null], $workDesk->summary($person('paula')));
        $this->assertSame(['goals' => 5, 'action' => 1, 'waiting' => 4, 'administration' => null, 'alerts' => null], $workDesk->summary($person('diego')));
        $this->assertSame(['goals' => 0, 'action' => 0, 'waiting' => 0, 'administration' => null, 'alerts' => null], $workDesk->summary($person('sofia')));
        $this->assertSame(3, $workDesk->uncoveredGoals()->count());
        $this->assertSame(['Relevamiento de locales disponibles'], $workDesk->orphanedReports()->pluck('title')->all());

        $this->actingAs($person('rosa'))->get(route('panel.desk'))->assertOk()->assertSee('Visita técnica a la Escuela N° 1');
        $this->actingAs($person('sofia'))->get(route('panel.desk'))->assertOk();
        $this->actingAs($person('carlos'))->get(route('panel.desk'))->assertForbidden();
    }

    public function test_demo_covers_measured_goals_and_participation_for_the_manual_captures(): void
    {
        $this->seed(WorkDeskDemoSeeder::class);
        $person = fn (string $key): User => User::query()->where('email', WorkDeskDemoSeeder::PEOPLE[$key]['email'])->firstOrFail();

        $accumulated = Goal::query()->where('measurement_mode', MeasurementMode::Simple)->sole();
        $this->assertEquals(240, $accumulated->indicator_goal);
        $this->assertEquals(65, $accumulated->indicator_progress);
        $this->assertEquals(65, $accumulated->reports()->approved()->where('type', 'progress')->sum('progress'));
        $this->assertSame(1, $accumulated->milestones()->whereNotNull('completed')->count());

        $periodic = Goal::query()->where('measurement_mode', MeasurementMode::Periodic)->sole();
        $periods = $periodic->periods()->orderBy('number')->get();
        $states = $periods->map(fn (GoalPeriod $period): PeriodState => $period->state())->unique()->values()->all();
        foreach ([PeriodState::Reported, PeriodState::Skipped, PeriodState::Overdue, PeriodState::Open, PeriodState::Upcoming] as $state) {
            $this->assertContains($state, $states);
        }
        $this->assertGreaterThan(1, $periods->map(fn (GoalPeriod $period): int => $period->starts_on->year)->unique()->count());

        $rosa = $person('rosa');
        $this->assertTrue($rosa->reporterGoals()->whereIn('goals.id', $rosa->responsibleGoals()->pluck('goals.id'))->exists());
        $this->assertSame(5, Report::query()->approved()->where('type', 'post')->count());
        $this->assertSame(2, $person('carlos')->subscriptions()->count());

        $commented = Report::query()->has('comments')->sole();
        $this->assertSame(1, Comment::query()->where('commentable_id', $commented->id)->whereNotNull('parent_id')->count());
        $this->assertSame(3, $commented->positiveTestimonies()->count());

        $this->assertSame(2, $person('diego')->unreadNotifications()->count());
        $this->assertSame(1, $person('diego')->readNotifications()->count());
    }

    public function test_demo_refuses_to_load_twice(): void
    {
        $this->seed(WorkDeskDemoSeeder::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La demo ya está cargada');

        $this->seed(WorkDeskDemoSeeder::class);
    }
}
