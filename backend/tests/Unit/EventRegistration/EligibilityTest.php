<?php

use App\Enum\EventCategory;
use App\Models\Competition;
use App\Models\CompetitionMember;
use App\Models\CompetitionRegistration;
use App\Models\Event;
use App\Models\User;
use App\Services\Eligibility\DefaultEligibilityChecker;
use App\Services\Eligibility\EligibilityFactory;
use App\Services\Eligibility\FashionShowEligibilityChecker;
use App\Services\Eligibility\RestylingEligibilityChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $dbName = config('database.connections.'.config('database.default').'.database');
    if (! str_ends_with((string) $dbName, '_test')) {
        throw new RuntimeException("ABORTED: Unsafe test database [{$dbName}]. Must end with _test.");
    }
});

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('routes event categories to the matching eligibility checker via factory', function () {
    $restyling = Event::factory()->category(EventCategory::RESTYLING)->make();
    $fashionShow = Event::factory()->category(EventCategory::FASHION_SHOW)->make();
    $talkshow = Event::factory()->category(EventCategory::TALKSHOW)->make();
    $seminar = Event::factory()->category(EventCategory::SEMINAR)->make();
    $workshop = Event::factory()->category(EventCategory::WORKSHOP)->make();

    expect(EligibilityFactory::make($restyling))->toBeInstanceOf(RestylingEligibilityChecker::class);
    expect(EligibilityFactory::make($fashionShow))->toBeInstanceOf(FashionShowEligibilityChecker::class);
    expect(EligibilityFactory::make($talkshow))->toBeInstanceOf(DefaultEligibilityChecker::class);
    expect(EligibilityFactory::make($seminar))->toBeInstanceOf(DefaultEligibilityChecker::class);
    expect(EligibilityFactory::make($workshop))->toBeInstanceOf(DefaultEligibilityChecker::class);
});

it('allows internal, external, and guest users in default eligibility checker', function () {
    $checker = new DefaultEligibilityChecker;
    $event = Event::factory()->category(EventCategory::TALKSHOW)->make();

    expect($checker->isEligible($event, User::factory()->internal()->make()))->toBeTrue();
    expect($checker->isEligible($event, User::factory()->external()->make()))->toBeTrue();
    expect($checker->isEligible($event, User::factory()->guest()->make()))->toBeTrue();
    expect($checker->getErrorMessage())->toBe('');
});

it('allows verified restyling leader and styling leader in restyling eligibility checker', function () {
    $checker = new RestylingEligibilityChecker;
    $event = Event::factory()->category(EventCategory::RESTYLING)->create();
    $restylingComp = Competition::factory()->group()->create(['name' => 'Restyling Challenge']);
    $stylingComp = Competition::factory()->group()->create(['name' => 'Editorial Styling']);
    $leaderA = User::factory()->external()->create();
    $leaderB = User::factory()->external()->create();

    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $leaderA->id,
        'competition_id' => $restylingComp->id,
    ]);
    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $leaderB->id,
        'competition_id' => $stylingComp->id,
    ]);

    expect($checker->isEligible($event, $leaderA))->toBeTrue();
    expect($checker->isEligible($event, $leaderB))->toBeTrue();
});

it('allows verified restyling team member in restyling eligibility checker', function () {
    $checker = new RestylingEligibilityChecker;
    $event = Event::factory()->category(EventCategory::RESTYLING)->create();
    $competition = Competition::factory()->group()->create(['name' => 'Restyling']);
    $leader = User::factory()->external()->create();
    $member = User::factory()->external()->create();

    $registration = CompetitionRegistration::factory()->verified()->create([
        'user_id' => $leader->id,
        'competition_id' => $competition->id,
    ]);
    CompetitionMember::create([
        'registration_id' => $registration->id,
        'user_id' => $member->id,
        'member_order' => 2,
    ]);

    expect($checker->isEligible($event, $member))->toBeTrue();
});

it('rejects users without verified restyling registration in restyling eligibility checker', function () {
    $checker = new RestylingEligibilityChecker;
    $event = Event::factory()->category(EventCategory::RESTYLING)->create();
    $restylingComp = Competition::factory()->group()->create(['name' => 'Restyling']);
    $otherComp = Competition::factory()->individual()->create(['name' => 'Fashion Sketch']);

    $noCompUser = User::factory()->external()->create();
    $pendingLeader = User::factory()->external()->create();
    $rejectedLeader = User::factory()->external()->create();
    $otherCompLeader = User::factory()->external()->create();

    CompetitionRegistration::factory()->pending()->create([
        'user_id' => $pendingLeader->id,
        'competition_id' => $restylingComp->id,
    ]);
    CompetitionRegistration::factory()->rejected()->create([
        'user_id' => $rejectedLeader->id,
        'competition_id' => $restylingComp->id,
    ]);
    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $otherCompLeader->id,
        'competition_id' => $otherComp->id,
    ]);

    expect($checker->isEligible($event, $noCompUser))->toBeFalse();
    expect($checker->isEligible($event, $pendingLeader))->toBeFalse();
    expect($checker->isEligible($event, $rejectedLeader))->toBeFalse();
    expect($checker->isEligible($event, $otherCompLeader))->toBeFalse();
    expect($checker->getErrorMessage())->not->toBeEmpty();
});

it('blocks verified non-leader group member from fashion show eligibility', function () {
    $checker = new FashionShowEligibilityChecker;
    $event = Event::factory()->category(EventCategory::FASHION_SHOW)->create();
    $groupComp = Competition::factory()->group()->create();
    $leader = User::factory()->external()->create();
    $member = User::factory()->external()->create();

    $registration = CompetitionRegistration::factory()->verified()->create([
        'user_id' => $leader->id,
        'competition_id' => $groupComp->id,
    ]);
    CompetitionMember::create([
        'registration_id' => $registration->id,
        'user_id' => $member->id,
        'member_order' => 2,
    ]);

    expect($checker->isEligible($event, $leader))->toBeTrue();
    expect($checker->isEligible($event, $member))->toBeFalse();
    expect($checker->getErrorMessage())->not->toBeEmpty();
});

it('allows unverified group members and verified individual participants in fashion show eligibility checker', function () {
    $checker = new FashionShowEligibilityChecker;
    $event = Event::factory()->category(EventCategory::FASHION_SHOW)->create();
    $groupComp = Competition::factory()->group()->create();
    $individualComp = Competition::factory()->individual()->create();
    $leader = User::factory()->external()->create();
    $pendingMember = User::factory()->external()->create();
    $individualUser = User::factory()->internal()->create();

    $pendingReg = CompetitionRegistration::factory()->pending()->create([
        'user_id' => $leader->id,
        'competition_id' => $groupComp->id,
    ]);
    CompetitionMember::create([
        'registration_id' => $pendingReg->id,
        'user_id' => $pendingMember->id,
        'member_order' => 2,
    ]);
    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $individualUser->id,
        'competition_id' => $individualComp->id,
    ]);

    expect($checker->isEligible($event, $pendingMember))->toBeTrue();
    expect($checker->isEligible($event, $individualUser))->toBeTrue();
});
