<?php

namespace Database\Seeders;

use App\Comment;
use App\Goal;
use App\GoalPeriod;
use App\ImageFile;
use App\Milestone;
use App\Notifications\GoalAssignmentNotification;
use App\Notifications\ReportReviewNotification;
use App\Objective;
use App\Organization;
use App\PfiCategory;
use App\Report;
use App\Role;
use App\Services\Indicators\Direction;
use App\Services\Indicators\GoalIndicatorConfigurator;
use App\Services\Indicators\MeasurementMode;
use App\Services\Indicators\Nature;
use App\Services\Indicators\PeriodType;
use App\Services\Indicators\TargetSemantics;
use App\Services\Reports\ReviewStatus;
use App\Testimony;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fictitious people, goals and reports that cover every section of the Mesa de trabajo, for visual review.
 *
 * Load it on a dedicated database, never on one with real data:
 * CACHE_STORE=array DB_DATABASE=participes_demo_mesa php artisan migrate:fresh --seed --seeder=WorkDeskDemoSeeder
 */
class WorkDeskDemoSeeder extends Seeder
{
    public const PASSWORD = 'participes';

    /** @var array<string, array{name: string, surname: string, email: string, admin?: bool, pfi?: string}> */
    public const PEOPLE = [
        'admin' => ['name' => 'Ana', 'surname' => 'Administración', 'email' => 'ana.admin@demo.test', 'admin' => true],
        'rosa' => ['name' => 'Rosa', 'surname' => 'Responsable', 'email' => 'rosa.responsable@demo.test', 'pfi' => 'Integrante MISTO'],
        'raul' => ['name' => 'Raúl', 'surname' => 'Corresponsable', 'email' => 'raul.corresponsable@demo.test', 'pfi' => 'Ente'],
        'paula' => ['name' => 'Paula', 'surname' => 'Reportera', 'email' => 'paula.reportera@demo.test', 'pfi' => 'Organismos MISP'],
        'diego' => ['name' => 'Diego', 'surname' => 'Reportero', 'email' => 'diego.reportero@demo.test', 'pfi' => 'Empresa'],
        'sofia' => ['name' => 'Sofía', 'surname' => 'Sin Metas', 'email' => 'sofia.sinmetas@demo.test', 'pfi' => 'Integrante MISTO'],
        'carlos' => ['name' => 'Carlos', 'surname' => 'Ciudadano', 'email' => 'carlos.ciudadano@demo.test'],
        'ernesto' => ['name' => 'Ernesto', 'surname' => 'Exintegrante', 'email' => 'ernesto.exintegrante@demo.test'],
    ];

    /** @var array<string, User> */
    private array $people = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('La demo de la Mesa de trabajo no se carga en producción.');
        }

        if (User::query()->where('email', self::PEOPLE['admin']['email'])->exists()) {
            throw new RuntimeException('La demo ya está cargada. Para regenerarla, recreá la base con migrate:fresh.');
        }

        if (! Role::query()->exists()) {
            $this->call([SettingsTableSeeder::class, FaqTableSeeder::class, RoleTableSeeder::class]);
        }

        // People go first so the base structure is authored by the demo administrator.
        $this->seedPeople();

        if (! Objective::query()->exists()) {
            $this->call([BaseDataAppSeeder::class, InitiativesSeeder::class]);
        }

        $this->seedGoalsAndReports();
    }

    private function seedPeople(): void
    {
        $userRole = Role::query()->where('name', 'user')->firstOrFail();
        $adminRole = Role::query()->where('name', 'admin')->firstOrFail();

        foreach (self::PEOPLE as $key => $person) {
            $user = new User();
            $user->forceFill([
                'name' => $person['name'],
                'surname' => $person['surname'],
                'email' => $person['email'],
                'email_verified_at' => now(),
                'password' => Hash::make(self::PASSWORD),
                'remember_token' => Str::random(10),
            ])->save();
            $user->roles()->attach($userRole);

            if ($person['admin'] ?? false) {
                $user->roles()->attach($adminRole);
            }

            $this->people[$key] = $user;
        }

        foreach (self::PEOPLE as $key => $person) {
            if (! isset($person['pfi'])) {
                continue;
            }

            $this->people[$key]->pfiMembership()->create(['added_by' => $this->people['admin']->id]);
            $this->people[$key]->pfiCategories()->attach(PfiCategory::query()->firstOrCreate(['name' => $person['pfi']]));
        }
    }

    private function seedGoalsAndReports(): void
    {
        [$procedures, $openData, $citizenService] = $this->pickObjectives();
        [$schools, $citizenOffice, $openDataOffice, $municipalities] = $this->seedOrganizations();
        ['rosa' => $rosa, 'raul' => $raul, 'paula' => $paula, 'diego' => $diego, 'ernesto' => $ernesto] = $this->people;

        $digitalization = $this->goal($procedures, 'Digitalizar los trámites de habilitación de obras', 'public', [$rosa], [$paula, $diego], $openDataOffice, [$municipalities]);
        $survey = $this->published($digitalization, $paula, 'Relevamiento de los trámites del circuito de habilitación', validator: $rosa, submittedDaysAgo: 30, attributes: ['tags' => ['trámites', 'relevamiento']]);
        $this->published($digitalization, $diego, 'Guía para profesionales publicada en el portal', validator: $rosa, submittedDaysAgo: 18, attributes: ['tags' => ['trámites', 'guía']]);
        $this->pending($digitalization, $ernesto, 'Encuesta de satisfacción a profesionales', submittedDaysAgo: 9, attendant: $diego);
        $this->pending($digitalization, $paula, 'Primer lote de formularios digitalizados', submittedDaysAgo: 6);
        $pilot = $this->returned($digitalization, $diego, 'Prueba piloto con tres municipios', reviewer: $rosa, reason: 'Falta indicar qué municipios participaron y adjuntar el informe de la prueba.', submittedDaysAgo: 5, reviewedDaysAgo: 2);
        $this->validated($digitalization, $paula, 'Mesa de ayuda para profesionales en funcionamiento', validator: $rosa, submittedDaysAgo: 4, validatedDaysAgo: 1);

        $training = $this->goal($procedures, 'Capacitar a equipos municipales en integridad', 'internal', [$rosa, $raul], [$paula], $municipalities);
        $this->closed($training, $paula, 'Convocatoria a municipios cerrada', validator: $rosa, submittedDaysAgo: 15, closedDaysAgo: 10);
        $this->returned($training, $paula, 'Asistencia al primer encuentro regional', reviewer: $raul, reason: 'Agregá el listado de municipios presentes.', submittedDaysAgo: 7, reviewedDaysAgo: 3);
        $this->validated($training, $paula, 'Materiales del curso actualizados', validator: $raul, submittedDaysAgo: 6, validatedDaysAgo: 1);
        $this->pending($training, $paula, 'Segundo encuentro regional de capacitación', submittedDaysAgo: 3);

        // Rosa holds both roles in this goal, so the Mesa de trabajo shows a single row for her.
        $maintenance = $this->goal($procedures, 'Mantenimiento preventivo de edificios escolares', 'public', [$rosa], [$paula, $rosa], $schools);
        $this->published($maintenance, $paula, 'Plan anual de mantenimiento aprobado', validator: $rosa, submittedDaysAgo: 40, attributes: ['tags' => ['escuelas', 'planificación']]);
        foreach (range(1, 7) as $school) {
            $this->pending($maintenance, $paula, "Visita técnica a la Escuela N° {$school}", submittedDaysAgo: 8 - $school);
        }

        $contracts = $this->goal($openData, 'Publicar las contrataciones en formato abierto', 'public', [], [$diego], $openDataOffice);
        $this->published($contracts, $diego, 'Catálogo de contrataciones 2025 disponible', validator: $this->people['admin'], submittedDaysAgo: 25, attributes: ['tags' => ['datos abiertos', 'contrataciones']]);
        $this->pending($contracts, $diego, 'Primer conjunto de datos publicado', submittedDaysAgo: 4);
        $this->goal($openData, 'Relevar el estado de las obras con inspección', 'public', [$raul], []);
        $this->goal($openData, 'Actualizar el registro de proveedores', 'public', [], []);
        $this->goal($openData, 'Auditar los convenios firmados en 2025', 'public', [], [], status: 'reached');

        $offices = $this->goal($citizenService, 'Ampliar la red de puntos de atención ciudadana', 'public', [$raul], [$rosa, $diego], $citizenOffice, [$municipalities]);
        $this->published($offices, $diego, 'Inauguración del punto de atención en Ensenada', validator: $raul, submittedDaysAgo: 35, attributes: ['tags' => ['atención ciudadana', 'Ensenada']]);
        $this->returned($offices, $ernesto, 'Relevamiento de locales disponibles', reviewer: $raul, reason: 'Completá la dirección de cada local relevado.', submittedDaysAgo: 15, reviewedDaysAgo: 12);
        $this->returned($offices, $rosa, 'Horarios extendidos los sábados', reviewer: $raul, reason: 'Indicá desde qué fecha rige el nuevo horario.', submittedDaysAgo: 4, reviewedDaysAgo: 1);
        $this->pending($offices, $rosa, 'Apertura del punto de atención en Berisso', submittedDaysAgo: 2);

        $complaints = $this->goal($citizenService, 'Reducir el tiempo de respuesta de los reclamos', 'internal', [$rosa], [$diego], $citizenOffice);
        $this->pending($complaints, $diego, 'Tablero de reclamos por municipio', submittedDaysAgo: 20);
        $this->validated($complaints, $diego, 'Protocolo de derivación de reclamos', validator: $rosa, submittedDaysAgo: 5, validatedDaysAgo: 2);

        $trainingProgress = $this->seedAccumulatedGoal($openData, $openDataOffice, $municipalities);
        $this->seedPeriodicGoal($citizenService, $citizenOffice);
        $this->seedParticipation($survey, [$procedures, $citizenService]);
        $this->seedNotifications($trainingProgress, $pilot);
    }

    /**
     * Accumulated goal of 240 people with 65 already applied, so the progress form shows new units, not totals.
     */
    private function seedAccumulatedGoal(Objective $objective, Organization $responsibleOrganization, Organization $participant): Report
    {
        ['raul' => $raul, 'paula' => $paula, 'diego' => $diego] = $this->people;

        $goal = $this->goal($objective, 'Capacitar a 240 personas en el uso de datos abiertos', 'public', [$raul], [$paula, $diego], $responsibleOrganization, [$participant]);
        app(GoalIndicatorConfigurator::class)->apply($goal, [
            'measurement_mode' => MeasurementMode::Simple->value,
            'indicator' => 'Personas capacitadas en el uso de datos abiertos',
            'indicator_unit' => 'personas',
            'indicator_frequency' => 'Trimestral',
            'indicator_goal' => 240,
            'indicator_progress' => 0,
        ]);

        $milestones = collect(['Convocatoria abierta a municipios', 'Primera cohorte capacitada', 'Evaluación final del programa'])
            ->map(function (string $title, int $index) use ($goal) {
                $milestone = new Milestone();
                $milestone->forceFill(['goal_id' => $goal->id, 'order' => $index + 1, 'title' => $title])->save();

                return $milestone;
            });
        $milestoneDate = now()->subDays(70)->startOfDay();
        $this->published($goal, $paula, 'Convocatoria a municipios publicada', validator: $raul, submittedDaysAgo: 70, attributes: [
            'type' => 'milestone',
            'milestone_achieved' => $milestones[0]->id,
            'proposed_milestone_date' => $milestoneDate,
        ]);
        $milestones[0]->forceFill(['completed' => $milestoneDate])->save();

        $progressReport = null;
        foreach ([[$paula, 'Primer taller de datos abiertos', 40, 50], [$diego, 'Segundo taller con equipos municipales', 25, 20]] as [$author, $title, $people, $submittedDaysAgo]) {
            $progressReport = $this->published($goal, $author, $title, validator: $raul, submittedDaysAgo: $submittedDaysAgo, attributes: [
                'type' => 'progress',
                'progress' => $people,
                'previous_progress' => $goal->indicator_progress,
                'tags' => ['capacitación'],
            ]);
            $goal->indicator_progress += $people;
            $goal->save();
        }

        return $progressReport;
    }

    /**
     * Quarterly goal spanning several years with reported, skipped, overdue, open and upcoming periods.
     */
    private function seedPeriodicGoal(Objective $objective, Organization $responsibleOrganization): void
    {
        ['admin' => $admin, 'raul' => $raul, 'paula' => $paula] = $this->people;
        $today = CarbonImmutable::today();
        $periodCount = 10;

        $goal = $this->goal($objective, 'Atender consultas en los puntos de atención ciudadana', 'public', [$raul], [$paula], $responsibleOrganization);
        app(GoalIndicatorConfigurator::class)->apply($goal, [
            'measurement_mode' => MeasurementMode::Periodic->value,
            'indicator' => 'Consultas atendidas por trimestre',
            'indicator_unit' => 'consultas',
            'indicator_formula' => 'Suma de las consultas atendidas en todos los puntos de atención durante el trimestre.',
            'indicator_direction' => Direction::HigherIsBetter->value,
            'indicator_nature' => Nature::Extensive->value,
            'target_semantics' => TargetSemantics::Incremental->value,
            'period_type' => PeriodType::Quarterly->value,
            'period_start' => $today->subYear()->startOfYear()->format('Y-m'),
            'period_count' => $periodCount,
            'period_targets' => array_fill(1, $periodCount, 500),
        ]);

        $endedPeriods = $goal->periods()->orderBy('number')->get()->filter(fn (GoalPeriod $period): bool => $period->ends_on->lt($today))->values();
        $measurements = [520, 470, 610, 455, 530, 580, 495];

        // The last ended period stays without a report so it shows as overdue; the second one is skipped.
        foreach ($endedPeriods->slice(0, -1) as $index => $period) {
            if ($period->number === 2) {
                $period->forceFill([
                    'skipped_at' => $period->ends_on->addDays(15),
                    'skipped_by' => $admin->id,
                    'skip_reason' => 'Los puntos de atención estuvieron cerrados por obras durante el trimestre.',
                ])->save();

                continue;
            }

            $submittedDaysAgo = (int) $period->ends_on->addDays(10)->diffInDays($today);
            $this->published($goal, $paula, "Consultas atendidas en el {$period->label()}", validator: $raul, submittedDaysAgo: $submittedDaysAgo, attributes: [
                'type' => 'progress',
                'goal_period_id' => $period->id,
                'measured_value' => $measurements[$index % count($measurements)],
                'tags' => ['atención ciudadana'],
            ]);
        }
    }

    /**
     * Subscriptions, comments, a reply and likes from people without a team role.
     *
     * @param  list<Objective>  $subscribedObjectives
     */
    private function seedParticipation(Report $report, array $subscribedObjectives): void
    {
        ['rosa' => $rosa, 'paula' => $paula, 'sofia' => $sofia, 'carlos' => $carlos] = $this->people;

        $carlos->subscriptions()->attach(array_map(fn (Objective $objective): int => $objective->id, $subscribedObjectives));

        $question = $this->comment($report, $carlos, '¿Está previsto sumar más municipios al relevamiento del circuito de habilitación?', edited: true);
        $this->comment($report, $rosa, 'Sí, la segunda etapa incorpora cinco municipios más durante el próximo trimestre.', parent: $question);
        $this->comment($report, $sofia, 'Muy útil contar con el detalle de cada trámite relevado.');

        foreach ([$carlos, $sofia, $paula] as $person) {
            $testimony = new Testimony();
            $testimony->forceFill(['report_id' => $report->id, 'user_id' => $person->id, 'value' => true])->save();
        }
    }

    private function comment(Report $report, User $author, string $content, ?Comment $parent = null, bool $edited = false): Comment
    {
        $comment = new Comment();
        $comment->forceFill([
            'content' => $content,
            'user_id' => $author->id,
            'parent_id' => $parent?->id,
            'edited' => $edited,
        ]);
        $comment->commentable()->associate($report);
        $comment->save();

        return $comment;
    }

    /**
     * Diego gets an assignment notice and a return notice pending, and a publication notice already read.
     */
    private function seedNotifications(Report $published, Report $returned): void
    {
        ['admin' => $admin, 'rosa' => $rosa, 'diego' => $diego] = $this->people;

        $diego->notifyNow(new ReportReviewNotification($published, 'published', $admin), ['database']);
        $diego->unreadNotifications()->update(['read_at' => now()]);
        $diego->notifyNow(new GoalAssignmentNotification($published->goal, ['reporter'], 'assigned', $admin), ['database']);
        $diego->notifyNow(new ReportReviewNotification($returned, 'returned', $rosa), ['database']);
    }

    /**
     * Two objectives of the first visible axis and one of another axis, so the Eje and Objetivo filters have something to split.
     *
     * @return array{Objective, Objective, Objective}
     */
    private function pickObjectives(): array
    {
        $objectives = Objective::query()
            ->with('strategicObjective')
            ->where('hidden', false)
            ->whereHas('strategicObjective')
            ->orderBy('id')
            ->get();
        $axisOf = fn (Objective $objective): int => (int) $objective->strategicObjective->category_id;
        $first = $objectives->first();
        $sameAxis = $first ? $objectives->first(fn (Objective $objective): bool => $objective->isNot($first) && $axisOf($objective) === $axisOf($first)) : null;
        $otherAxis = $first ? $objectives->first(fn (Objective $objective): bool => $axisOf($objective) !== $axisOf($first)) : null;

        if (! $first || ! $sameAxis || ! $otherAxis) {
            throw new RuntimeException('La demo necesita dos ejes con objetivos visibles y al menos dos objetivos en el primero.');
        }

        return [$first, $sameAxis, $otherAxis];
    }

    /**
     * @return list<Organization>
     */
    private function seedOrganizations(): array
    {
        return array_map(function (string $name): Organization {
            $organization = new Organization();
            $organization->name = $name;
            $organization->description = 'Organización ficticia de la demo de la Mesa de trabajo.';
            $organization->save();

            $logo = new ImageFile();
            $logo->name = 'default-organization.png';
            $logo->size = '100';
            $logo->mime = 'image/png';
            $logo->path = '/img/default-organization.png';
            $organization->logo()->save($logo);

            return $organization;
        }, [
            'Dirección de Infraestructura Escolar',
            'Dirección de Atención Ciudadana',
            'Oficina de Datos Abiertos',
            'Consejo de Municipios',
        ]);
    }

    /**
     * @param  list<User>  $responsibles
     * @param  list<User>  $reporters
     * @param  list<Organization>  $participants
     */
    private function goal(Objective $objective, string $title, string $visibility, array $responsibles, array $reporters, ?Organization $responsibleOrganization = null, array $participants = [], string $status = 'ongoing'): Goal
    {
        $goal = new Goal();
        $goal->forceFill([
            'title' => $title,
            'status' => $status,
            'visibility' => $visibility,
            'objective_id' => $objective->id,
            'responsible_organization_id' => $responsibleOrganization?->id,
        ])->save();

        $assignedBy = ['assigned_by' => $this->people['admin']->id];
        foreach ($responsibles as $responsible) {
            $goal->responsibles()->attach($responsible->id, $assignedBy);
        }
        foreach ($reporters as $reporter) {
            $goal->reporters()->attach($reporter->id, $assignedBy);
        }
        $goal->participantOrganizations()->attach(array_map(fn (Organization $organization): int => $organization->id, $participants));

        return $goal;
    }

    private function pending(Goal $goal, User $author, string $title, int $submittedDaysAgo, ?User $attendant = null): Report
    {
        return $this->report($goal, $author, $title, ReviewStatus::Pending, $submittedDaysAgo, ['attendant_id' => ($attendant ?? $author)->id]);
    }

    private function returned(Goal $goal, User $author, string $title, User $reviewer, string $reason, int $submittedDaysAgo, int $reviewedDaysAgo): Report
    {
        return $this->report($goal, $author, $title, ReviewStatus::Returned, $submittedDaysAgo, [
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now()->subDays($reviewedDaysAgo),
            'return_reason' => $reason,
            'review_version' => 2,
        ]);
    }

    private function validated(Goal $goal, User $author, string $title, User $validator, int $submittedDaysAgo, int $validatedDaysAgo): Report
    {
        return $this->report($goal, $author, $title, ReviewStatus::Validated, $submittedDaysAgo, [
            'validated_by' => $validator->id,
            'validated_at' => now()->subDays($validatedDaysAgo),
            'review_version' => 2,
        ]);
    }

    private function closed(Goal $goal, User $author, string $title, User $validator, int $submittedDaysAgo, int $closedDaysAgo): Report
    {
        return $this->report($goal, $author, $title, ReviewStatus::Validated, $submittedDaysAgo, [
            'validated_by' => $validator->id,
            'validated_at' => now()->subDays($closedDaysAgo + 1),
            'closed_by' => $this->people['admin']->id,
            'closed_at' => now()->subDays($closedDaysAgo),
            'review_version' => 3,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function published(Goal $goal, User $author, string $title, User $validator, int $submittedDaysAgo, array $attributes = []): Report
    {
        return $this->report($goal, $author, $title, ReviewStatus::Approved, $submittedDaysAgo, $attributes + [
            'validated_by' => $validator->id,
            'validated_at' => now()->subDays($submittedDaysAgo - 2),
            'reviewed_by' => $this->people['admin']->id,
            'reviewed_at' => now()->subDays($submittedDaysAgo - 3),
            'organizations_snapshot' => $goal->organizationsSnapshot(),
            'review_version' => 3,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function report(Goal $goal, User $author, string $title, ReviewStatus $status, int $submittedDaysAgo, array $attributes): Report
    {
        $submittedAt = now()->subDays($submittedDaysAgo);
        $report = new Report();
        $report->forceFill(array_replace([
            'goal_id' => $goal->id,
            'author_id' => $author->id,
            'attendant_id' => $author->id,
            'type' => 'post',
            'title' => $title,
            'content' => 'Reporte ficticio de la demo de la Mesa de trabajo. Resume las acciones del período, los resultados obtenidos y los próximos pasos acordados con el equipo.',
            'tags' => [],
            'date' => $submittedAt,
            'review_status' => $status,
            'submitted_at' => $submittedAt,
            'created_at' => $submittedAt,
            'updated_at' => $submittedAt,
        ], $attributes))->save();

        return $report;
    }
}
