# school-os/module-testkit

What a School OS module's own repository needs to test itself without the host: `require-dev` it next to
`school-os/module-api`.

- **The boundary check** (`vendor/bin/module-boundary`, `BoundaryCheck`): on the syntax tree of the package's PHP
  files, its code uses only its own namespaces, `SchoolOs\ModuleApi\`, `Psr\` and PHP itself, and its SQL names only
  the tables of its manifest. A host class is a breach however it is written. It checks honest code against the rules;
  it is not a sandbox, and a table name built at runtime is not seen.
- **Fakes of the ports**: `PdoDatabase` (the database port on any PDO, `PdoDatabase::sqlite()` in memory),
  `FakeActor`, `FakeInstitution`, `FakeSettings` (the module's registered settings with their defaults), `FrozenClock`
  (PSR-20), `RenderedPage` (the page port without the frame), `TestView` (a template rendered as the host would; the
  templates port too), `TestResponses`, `FakeStaffDirectory`, `FakeStudentDirectory`, `FakeTeacherDirectory`,
  `FakeRooms`, `FakeRoomBookings`, `FakeEditableSettings`, `FakeTimedSwitches`, `FakePdf`, `FakeUploads`,
  `TempFileStore`, `FakeSchoolNetwork`, `FakeLiveSlides`, and the recording ones (`RecordingNotifier`, `RecordingDirectMailer`, `RecordingStudentNotifier`,
  `RecordingCalendarInvalidation`).
- **`RecordingRegistrar`**: what a module registers, to assert on.

Inside the School OS repository the package comes from its path repository (`composer.json`'s `repositories` points at
`../module-api`; Composer reads it only when this package is the root). Its own checks: `composer install &&
vendor/bin/phpunit && vendor/bin/phpstan analyse -c phpstan.neon.dist`.

Versions follow the module API's major version (`CHANGELOG.md`). It is released with the API, by the same export
(the module API's README, „Versions and release”): in its release repository `composer.json` has no `repositories`, and
`school-os/module-api` comes from the API's release repository. The source and the licence: `NOTICE`.
