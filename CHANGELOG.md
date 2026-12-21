# Changelog

## 2.3.5 (2026-12-21)
<!-- release-inputs: sha256:a023827edcd75ac00c39cc527d5c1c69955cff6478fd952535e33c41797f56fb -->

- docs(license): replace the product licences with one School OS licence

## 2.3.4 (2026-12-10)
<!-- release-inputs: sha256:95bf8882b9947060165d03f974c3371b0df3e5c4bcaff65c0da36f2903d5894b -->

- docs(packages): point to the public text of the School OS development licence
- fix(packages): link the development licence's real public place instead of a placeholder

## 2.3.3 (2026-12-10)
<!-- release-inputs: sha256:f6c2539125ab79299574b480b3d117671219844b29b2d9d58161cbfb3ca78050 -->

- docs(packages): license the module API, test kit and integration contract under Apache-2.0

## 2.3.2 (2026-12-04)
<!-- release-inputs: sha256:9892b93863095bc3c6d86479f79ac176b9dad4ce2242732c4fcd6d56f69d81e5 -->

- fix(testkit): drop the unreachable null check on a fake poster image

## 2.3.1 (2026-12-03)
<!-- release-inputs: sha256:ab0a52bb656f98556a97ad83e46517e8faf912001110ff9361d66c455f84326d -->

- docs(packages): make the exported components' texts generic and English
- docs(packages): give the test kit's standalone setup and drop commit and pull request wording

## 2.3.0 (2026-12-02)
<!-- release-inputs: sha256:242be15d621bbf293d934927228b006b6dd2be48dbd49c8c54b89992d1cfd64c -->

For `school-os/module-api` 2.3, the bound events of `core.calendar` 1.1: `FakeCalendarProvider` implements
`BoundEvents` (an event read, written and deleted by its id, a cancelled one written to life, a series' occurrences; its
`series()` gives no cancelled series; `cut()` makes an occurrence its series' rule no more gives), and `CalendarConformance` checks the capability's rules when the adapter declares it.

## 2.2.0 (2026-12-02)

For `school-os/module-api` 2.2, the directory (`core.directory`): `FakeDirectoryProvider` (an in-memory directory
keeping the port's rules, switchable per capability, id kind and own domains; guests, administrators, an address given
to a new account and lost answers for a host's tests) and `DirectoryConformance` (an adapter's shared invariants,
without a host).
The website's posters (`core.website_feed`): `FakeWebsiteFeed` (an in-memory website keeping the port's rules:
posters with their images, a list that left entries out, an unreadable list or image, every image fetched kept) and
`WebsiteFeedConformance` (an adapter's shared invariants, without a host).

## 2.1.0 (2026-12-01)

For `school-os/module-api` 2.1: `TestView` has `themeAttributes()` and `themeHead()` (fixed markup, for a template's
tests).
The integration contract: `RecordingRegistrar` records `integrationFunction()` and `integrationAdapter()`;
`FakeAdapters` (the module's functions bound by the test, with the host's fit rules), `FakeOutboundHttp` (queued answers
or failures, its allowlist, every call kept) and `InboundConformance` (a function handler's shared invariants without a
host: accepted once, a duplicate after, the source in the key, wrong data refused without a commit).
The calendar sync (`core.calendar`): `FakeCalendarProvider` (an in-memory calendar keeping the port's rules,
switchable per capability, id kind and writable calendars; outside edits, moves, removals, expired cursors and lost
answers for a host's tests) and `CalendarConformance` (an adapter's shared invariants, without a host).
The permission contract: `RecordingRegistrar` implements the optional
`PermissionRegistrar` too and records `permission()`, `permissionBundle()` and `positionType()`,
gives the module's own rights as the host counts them (`ownRights()`) and what the host would refuse at startup
(`ownRightProblems()`); `FakePermissions` (made-up effective rights in the institution or a unit, only the module's own).

## 2.0.0 (2026-11-27)

The first version, for `school-os/module-api` 2.x: the boundary check (`vendor/bin/module-boundary`), the fakes of the
ports (`PdoDatabase`, `FakeActor`, `FakeInstitution`, `FakeSettings`, `FrozenClock`, `RenderedPage`, `TestView`) and
`RecordingRegistrar`.
The fakes of the ports added for the Alapítvány's conversion: `TestResponses`, `FakeStaffDirectory`,
`RecordingNotifier`, `RecordingDirectMailer`, `FakeEditableSettings`, `FakeUploads`, `TempFileStore`; `RecordingRegistrar`
records the roles, direct mails, settings pages, editable settings, account data and setup requirements.
The fakes of the further new ports: `FakeStudentDirectory`, `FakeTeacherDirectory`,
`FakeRooms`, `FakeRoomBookings` (overlapping times of a room conflict), `RecordingCalendarInvalidation`,
`RecordingStudentNotifier`, `FakePdf`, `FakeTimedSwitches`; `TestView` is the templates port too and has the room picker,
`TestResponses::pdf()`, `FakeActor`'s teacher id, `FakeInstitution::appUrl()`, `FakeEditableSettings` checks the new
field types and keeps the module's own state; `RecordingRegistrar` records the new registrations.
The fakes of the ports added for the InfoTV's conversion: `FakeSchoolNetwork`, `FakeLiveSlides`; `FakeInstitution::website()`.
For the close of the conversions: `RecordingRegistrar` records the parent portal modules.
