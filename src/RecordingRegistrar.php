<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Auth\AccessSource;
use SchoolOs\ModuleApi\Auth\Permission;
use SchoolOs\ModuleApi\Auth\PermissionBundle;
use SchoolOs\ModuleApi\Auth\PermissionRegistrar;
use SchoolOs\ModuleApi\Auth\PositionType;
use SchoolOs\ModuleApi\Auth\Role;
use SchoolOs\ModuleApi\Calendar\CalendarSource;
use SchoolOs\ModuleApi\Data\AccountData;
use SchoolOs\ModuleApi\Data\ParentDeleteBlocker;
use SchoolOs\ModuleApi\Data\Reference;
use SchoolOs\ModuleApi\Data\StudentData;
use SchoolOs\ModuleApi\Data\YearEndStep;
use SchoolOs\ModuleApi\Http\Route;
use SchoolOs\ModuleApi\Integration\IntegrationAdapter;
use SchoolOs\ModuleApi\Integration\IntegrationFunction;
use SchoolOs\ModuleApi\Job\Job;
use SchoolOs\ModuleApi\Kiosk\Kiosk;
use SchoolOs\ModuleApi\Menu\MainModule;
use SchoolOs\ModuleApi\Menu\PlacedScreen;
use SchoolOs\ModuleApi\Module;
use SchoolOs\ModuleApi\Notification\DirectMail;
use SchoolOs\ModuleApi\Notification\Notification;
use SchoolOs\ModuleApi\Notification\StudentChannel;
use SchoolOs\ModuleApi\Overview\DaySectionSource;
use SchoolOs\ModuleApi\Overview\HighlightSource;
use SchoolOs\ModuleApi\Overview\HomeroomSectionSource;
use SchoolOs\ModuleApi\Overview\LiveSlideSource;
use SchoolOs\ModuleApi\Overview\UpcomingSource;
use SchoolOs\ModuleApi\Portal\DayItemSource;
use SchoolOs\ModuleApi\Portal\OpeningNoticeSource;
use SchoolOs\ModuleApi\Portal\ParentPortalModule;
use SchoolOs\ModuleApi\Portal\StudentPortalModule;
use SchoolOs\ModuleApi\Registrar;
use SchoolOs\ModuleApi\Rooms\BookingLink;
use SchoolOs\ModuleApi\Rooms\BookingParticipantSource;
use SchoolOs\ModuleApi\Rooms\BookingSource;
use SchoolOs\ModuleApi\Rooms\ReceptionVisitorSource;
use SchoolOs\ModuleApi\Rooms\RoomRequestSource;
use SchoolOs\ModuleApi\Settings\FieldGroup;
use SchoolOs\ModuleApi\Settings\Setting;
use SchoolOs\ModuleApi\Settings\SettingsPage;
use SchoolOs\ModuleApi\Settings\TimedSwitch;
use SchoolOs\ModuleApi\Setup\Requirement;

/** A registrar that keeps what a module registered, for a test to look at. */
final class RecordingRegistrar implements Registrar, PermissionRegistrar
{
    /** @var list<MainModule> */
    public array $mainModules = [];

    /** @var list<Route> */
    public array $routes = [];

    /** @var list<IntegrationFunction> */
    public array $integrationFunctions = [];

    /** @var list<IntegrationAdapter> */
    public array $integrationAdapters = [];

    /** @var array<string,Permission> right → what the module declares of it */
    public array $permissions = [];

    /** @var array<string,PermissionBundle> id → the bundle */
    public array $permissionBundles = [];

    /** @var array<string,PositionType> type → its declaration */
    public array $positionTypes = [];

    /** @var list<Job> */
    public array $jobs = [];

    /** @var array<string,Setting> */
    public array $settings = [];

    /** @var list<StudentPortalModule> */
    public array $studentPortalModules = [];

    /** @var list<ParentPortalModule> */
    public array $parentPortalModules = [];

    /** @var list<string> */
    public array $portalStylesheets = [];

    /** @var list<Kiosk> */
    public array $kiosks = [];

    /** @var list<Notification> */
    public array $notifications = [];

    /** @var list<DirectMail> */
    public array $directMails = [];

    /** @var list<Role> */
    public array $roles = [];

    /** @var list<SettingsPage> */
    public array $settingsPages = [];

    /** @var list<FieldGroup> */
    public array $editableSettings = [];

    public ?AccountData $accountData = null;

    /** @var list<Requirement> */
    public array $setupRequirements = [];

    /** @var list<PlacedScreen> */
    public array $placedScreens = [];

    /** @var list<TimedSwitch> */
    public array $timedSwitches = [];

    /** @var list<StudentChannel> */
    public array $studentChannels = [];

    /** @var array<string,class-string<OpeningNoticeSource>> key → source */
    public array $openingNotices = [];

    /** @var list<class-string<CalendarSource>> */
    public array $calendarSources = [];

    /** @var list<class-string<HighlightSource>> */
    public array $overviewHighlights = [];

    /** @var list<class-string<HomeroomSectionSource>> */
    public array $homeroomSections = [];

    /** @var list<class-string<ReceptionVisitorSource>> */
    public array $receptionVisitors = [];

    /** @var array<string,class-string<LiveSlideSource>> key → source */
    public array $liveSlides = [];

    /** @var list<class-string<DayItemSource>> */
    public array $portalDayItems = [];

    /** @var list<BookingSource> */
    public array $bookingSources = [];

    /** @var list<StudentData> */
    public array $studentData = [];

    /** @var list<Reference> */
    public array $teacherReferences = [];

    /** @var list<Reference> */
    public array $roomNameReferences = [];

    /** @var list<Reference> */
    public array $roomIdReferences = [];

    /** @var list<class-string<BookingParticipantSource>> */
    public array $bookingParticipants = [];

    /** @var list<BookingLink> */
    public array $bookingLinks = [];

    /** @var array<string,class-string<RoomRequestSource>> booking source → handler */
    public array $roomRequestSources = [];

    /** @var array<string,array{source:class-string<AccessSource>,before:string}> kind → source */
    public array $accessSources = [];

    /** @var list<class-string<DaySectionSource>> */
    public array $overviewDaySections = [];

    /** @var list<class-string<UpcomingSource>> */
    public array $overviewUpcoming = [];

    /** @var list<Reference> */
    public array $parentReferences = [];

    /** @var list<ParentDeleteBlocker> */
    public array $parentDeleteBlockers = [];

    /** @var ?class-string<YearEndStep> */
    public ?string $yearEndStep = null;

    /** A module's registrations. */
    public static function of(Module $module): self
    {
        $registrar = new self();
        $module->register($registrar);
        return $registrar;
    }

    public function mainModule(MainModule $mainModule): void
    {
        $this->mainModules[] = $mainModule;
    }

    public function route(Route $route): void
    {
        $this->routes[] = $route;
    }

    public function job(Job $job): void
    {
        $this->jobs[] = $job;
    }

    public function setting(string $name, Setting $setting): void
    {
        $this->settings[$name] = $setting;
    }

    public function studentPortalModule(StudentPortalModule $module): void
    {
        $this->studentPortalModules[] = $module;
    }

    public function parentPortalModule(ParentPortalModule $module): void
    {
        $this->parentPortalModules[] = $module;
    }

    public function portalStylesheet(string $path): void
    {
        $this->portalStylesheets[] = $path;
    }

    public function kiosk(Kiosk $kiosk): void
    {
        $this->kiosks[] = $kiosk;
    }

    public function notification(Notification $notification): void
    {
        $this->notifications[] = $notification;
    }

    public function directMail(DirectMail $mail): void
    {
        $this->directMails[] = $mail;
    }

    public function role(Role $role): void
    {
        $this->roles[] = $role;
    }

    public function settingsPage(SettingsPage $page): void
    {
        $this->settingsPages[] = $page;
    }

    public function editableSettings(FieldGroup $group): void
    {
        $this->editableSettings[] = $group;
    }

    public function accountData(AccountData $accountData): void
    {
        $this->accountData = $accountData;
    }

    public function setupRequirement(Requirement $requirement): void
    {
        $this->setupRequirements[] = $requirement;
    }

    public function placedScreen(PlacedScreen $screen): void
    {
        $this->placedScreens[] = $screen;
    }

    public function timedSwitch(TimedSwitch $switch): void
    {
        $this->timedSwitches[] = $switch;
    }

    public function studentChannel(StudentChannel $channel): void
    {
        $this->studentChannels[] = $channel;
    }

    public function openingNotice(string $key, string $source): void
    {
        $this->openingNotices[$key] = $source;
    }

    public function calendarSource(string $source): void
    {
        $this->calendarSources[] = $source;
    }

    public function overviewHighlight(string $source): void
    {
        $this->overviewHighlights[] = $source;
    }

    public function homeroomSection(string $source): void
    {
        $this->homeroomSections[] = $source;
    }

    public function receptionVisitors(string $source): void
    {
        $this->receptionVisitors[] = $source;
    }

    public function liveSlide(string $key, string $source): void
    {
        $this->liveSlides[$key] = $source;
    }

    public function portalDayItems(string $source): void
    {
        $this->portalDayItems[] = $source;
    }

    public function bookingSource(BookingSource $source): void
    {
        $this->bookingSources[] = $source;
    }

    public function studentData(StudentData $data): void
    {
        $this->studentData[] = $data;
    }

    public function teacherReference(Reference $reference): void
    {
        $this->teacherReferences[] = $reference;
    }

    public function roomNameReference(Reference $reference): void
    {
        $this->roomNameReferences[] = $reference;
    }

    public function roomIdReference(Reference $reference): void
    {
        $this->roomIdReferences[] = $reference;
    }

    public function bookingParticipants(string $source): void
    {
        $this->bookingParticipants[] = $source;
    }

    public function bookingLink(BookingLink $link): void
    {
        $this->bookingLinks[] = $link;
    }

    public function roomRequestSource(string $source, string $handler): void
    {
        $this->roomRequestSources[$source] = $handler;
    }

    public function accessSource(string $kind, string $source, string $before = ''): void
    {
        $this->accessSources[$kind] = ['source' => $source, 'before' => $before];
    }

    public function overviewDaySection(string $source): void
    {
        $this->overviewDaySections[] = $source;
    }

    public function overviewUpcoming(string $source): void
    {
        $this->overviewUpcoming[] = $source;
    }

    public function parentReference(Reference $reference): void
    {
        $this->parentReferences[] = $reference;
    }

    public function parentDeleteBlocker(ParentDeleteBlocker $blocker): void
    {
        $this->parentDeleteBlockers[] = $blocker;
    }

    public function yearEndStep(string $step): void
    {
        $this->yearEndStep = $step;
    }

    public function integrationFunction(IntegrationFunction $function): void
    {
        $this->integrationFunctions[] = $function;
    }

    public function integrationAdapter(IntegrationAdapter $adapter): void
    {
        $this->integrationAdapters[] = $adapter;
    }

    public function permission(Permission $permission): void
    {
        $this->permissions[$permission->right] = $permission;
    }

    public function permissionBundle(PermissionBundle $bundle): void
    {
        $this->permissionBundles[$bundle->id] = $bundle;
    }

    public function positionType(PositionType $type): void
    {
        $this->positionTypes[$type->type] = $type;
    }

    /**
     * The module's own rights, as the host counts them (D-26): its own and its placed screens' `<key>_o`/`<key>_i` (not a
     * role's screen) and its main modules' action rights. A bundle or a declaration of any other right is refused by
     * the host at startup ({@see ownRightProblems()}).
     *
     * @return list<string>
     */
    public function ownRights(): array
    {
        $rights = [];
        $screens = [];
        foreach ($this->mainModules as $mainModule) {
            array_push($screens, ...$mainModule->screens);
        }
        foreach ($this->placedScreens as $placed) {
            $screens[] = $placed->screen;
        }
        foreach ($screens as $screen) {
            if ($screen->role === null) {
                array_push($rights, $screen->key.'_o', $screen->key.'_i');
            }
        }
        foreach ($this->mainModules as $mainModule) {
            array_push($rights, ...array_keys($mainModule->rights));
        }
        return $rights;
    }

    /**
     * What the host would refuse at startup in the module's rights declarations (D-26), without a host: a bundle or a
     * position type outside the module's namespace, a bundle or a declaration of a right that is not its own, a bundle
     * naming a position type that is neither the host's (`school.…`) nor its own. Empty: none.
     *
     * @return list<string>
     */
    public function ownRightProblems(string $module): array
    {
        $own = array_flip($this->ownRights());
        $problems = [];
        foreach ($this->positionTypes as $type) {
            if ($type->owner() !== $module) {
                $problems[] = "position type {$type->type} is not in the namespace $module.…";
            }
        }
        foreach ($this->permissionBundles as $bundle) {
            if ($bundle->owner() !== $module) {
                $problems[] = "permission bundle {$bundle->id} is not in the namespace $module.…";
            }
            foreach ($bundle->rights as $right) {
                if (!isset($own[$right])) {
                    $problems[] = "permission bundle {$bundle->id} lists $right, not the module's own right";
                }
            }
            foreach ($bundle->positions as $position) {
                if (!str_starts_with($position, 'school.') && !(str_starts_with($position, $module.'.') && isset($this->positionTypes[$position]))) {
                    $problems[] = "permission bundle {$bundle->id} names the position type $position, neither school.… nor its own";
                }
            }
        }
        foreach (array_keys($this->permissions) as $right) {
            if (!isset($own[$right])) {
                $problems[] = "declared right $right is not the module's own";
            }
        }
        return $problems;
    }

    /**
     * Every editable setting the module registered (its settings pages' and its other groups'), by key.
     *
     * @return array<string,\SchoolOs\ModuleApi\Settings\Field>
     */
    public function editableFields(): array
    {
        $fields = [];
        foreach ([...array_merge(...array_map(static fn (SettingsPage $page): array => $page->groups, $this->settingsPages)), ...$this->editableSettings] as $group) {
            foreach ($group->fields as $field) {
                $fields[$field->key] = $field;
            }
        }
        return $fields;
    }
}
