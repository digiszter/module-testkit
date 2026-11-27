# Changelog

## 2.0.0 (2026-11-27)

The first version, for `school-os/module-api` 2.x: the boundary check (`vendor/bin/module-boundary`), the fakes of the
ports (`PdoDatabase`, `FakeActor`, `FakeInstitution`, `FakeSettings`, `FrozenClock`, `RenderedPage`, `TestView`) and
`RecordingRegistrar`.
The fakes of the ports added for the Alapítvány's conversion: `TestResponses`, `FakeStaffDirectory`,
`RecordingNotifier`, `RecordingDirectMailer`, `FakeEditableSettings`, `FakeUploads`, `TempFileStore`; `RecordingRegistrar`
records the roles, direct mails, settings pages, editable settings, account data and setup requirements.
The fakes of the ports added for the Szent Imre-nap's conversion: `FakeStudentDirectory`, `FakeTeacherDirectory`,
`FakeRooms`, `FakeRoomBookings` (overlapping times of a room conflict), `RecordingCalendarInvalidation`,
`RecordingStudentNotifier`, `FakePdf`, `FakeTimedSwitches`; `TestView` is the templates port too and has the room picker,
`TestResponses::pdf()`, `FakeActor`'s teacher id, `FakeInstitution::appUrl()`, `FakeEditableSettings` checks the new
field types and keeps the module's own state; `RecordingRegistrar` records the new registrations.
The fakes of the ports added for the InfoTV's conversion: `FakeSchoolNetwork`, `FakeLiveSlides`; `FakeInstitution::website()`.
For the close of the conversions (T-031 8/8): `RecordingRegistrar` records the parent portal modules.
