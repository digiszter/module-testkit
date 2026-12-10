# school-os/module-testkit

What a School OS module needs to test itself without the host.

## Install

A development dependency next to `school-os/module-api`, both from their release repositories:

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/<owner>/module-api"},
        {"type": "vcs", "url": "https://github.com/<owner>/module-testkit"}
    ],
    "require": {"school-os/module-api": "^2"},
    "require-dev": {"school-os/module-testkit": "^2"}
}
```

## Contents

- **The boundary check** (`vendor/bin/module-boundary [<directory>]`, `BoundaryCheck`): on the syntax tree of the
  package's PHP files, its code uses only its own namespaces, `SchoolOs\ModuleApi\`, `Psr\` and PHP itself, and its SQL
  names only the tables of its manifest. Exit 0: no breach. It checks honest code against the rules; it is not a
  sandbox, and a table name built at runtime is not seen.
- **`RecordingRegistrar`**: what a module registers, to assert on, and what the host would refuse in its rights
  declarations (`ownRightProblems()`).
- **Fakes of the ports**: `PdoDatabase` (the database port on any PDO, `PdoDatabase::sqlite()` in memory), `FakeActor`,
  `FakeInstitution`, `FakeSettings`, `FakeEditableSettings`, `FakeTimedSwitches`, `FakePermissions`, `FrozenClock`
  (PSR-20), `RenderedPage` (the page port without the frame), `TestView` (a template rendered as the host would),
  `TestResponses`, `FakeFlash`, `FakePdf`, `FakeUploads`, `TempFileStore`, `FakeSeats`, the directories
  (`FakeStaffDirectory`, `FakeStudentDirectory`, `FakeTeacherDirectory`, `FakeParentDirectory`, `FakeNameMatcher`),
  the rooms (`FakeRooms`, `FakeRoomBookings`, `FakeItemBookings`), `FakeSchoolCalendar`, `FakeSchoolNetwork`,
  `FakeLiveSlides`, and the recording ones (`RecordingNotifier`, `RecordingDirectMailer`, `RecordingStudentNotifier`,
  `RecordingCalendarInvalidation`).
- **Integration functions**: `FakeAdapters` (the host's binding rules), `FakeOutboundHttp` (allowlist, recorded calls),
  `FakeCalendarProvider`, `FakeDirectoryProvider`, `FakeWebsiteFeed`, and the conformance checks of a handler or an
  adapter (`InboundConformance`, `CalendarConformance`, `DirectoryConformance`, `WebsiteFeedConformance`).

## Development

`school-os/module-api` comes from its release repository:

```sh
composer config repositories.module-api vcs https://github.com/<owner>/module-api
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse -c phpstan.neon.dist
```

## Versions

[SemVer](https://semver.org/), recorded in `CHANGELOG.md`; a version is the tag `X.Y.Z` (without `v`), and its major
version follows the module API's. The package is developed in the School OS repository (see Source below).

## Source

This package is developed in the School OS repository. Its release repository is a one-way, automatic export with
one snapshot per released version, traceable to its source. Nothing is developed in the release repository and nothing
is merged back from it; a change goes into the School OS repository and reaches the package with its next released
version.

## Licence

Copyright 2026 Frank Tamás. Licensed under the Apache License, Version 2.0 (`LICENSE`, `NOTICE`). A version released
before this licence keeps the terms it was released under.

Developing against the School OS development image (`ghcr.io/<owner>/school-os-dev`) is subject to the School OS
Development License, not to this package's licence. Its full text, with the licence structure it builds on, is
published with the integration contract: https://github.com/digiszter/integration-contract/tree/main/school-os-license
(each version under the tag of the contract version that carried it).
