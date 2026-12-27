# PedaPilot: teaching dashboard for Moodle

Component `report_coursedash`, version 0.16.1. Developed by the technical team of the Virtual University of Tunis (UVT).

PedaPilot is a course report that gives teachers a one-page view of their class.

## Features

- Overview of enrolled students and course content
- Attendance and engagement: active and inactive students, activity heatmap, most opened and never opened activities
- Progress, assignment submissions and grade distribution (when the course uses them)
- Grading queue: assignments, quiz attempts and unanswered forum discussions
- Students at risk, direct messaging and message tracking
- Detailed table per student, with export and printing
- Manual and automatic rewards (automatic rules are off by default)
- Optional engagement leaderboard (off by default in each course; students can hide their name)
- Personal dashboard for students

## Requirements

Moodle 5.0 or later. Languages: English and French.

## Installation

1. Copy the plugin to `report/coursedash` (`public/report/coursedash` from Moodle 5.1).
2. Log in as administrator and run the database upgrade.
3. Adjust the thresholds in Site administration > Plugins > Reports > PedaPilot.

Teachers find the report in the course "More" menu.

## Gender breakdown

Shown as totals only, never per student. It is read from a profile field chosen by the administrator.
Estimation from first names is **disabled by default** and can be enabled in the plugin settings.

## Privacy and security

The plugin implements the Moodle Privacy API. See `SECURITE.md` (in French) for access controls.

## Data sources

Moodle tables read through the `$DB` API: last course access, standard log, activity and course completion,
assignment submissions and extensions, and grades.

## Known limitations

- Team submissions and assignment date overrides are not taken into account (individual extensions are).
- Logs are read live, which may be slow on very large courses.
- "Since course start" is limited to one year in charts.

## JavaScript

`amd/build/dashboard.min.js` was built by hand. Rebuild it with `npx grunt amd --root=report/coursedash`.

## License

GNU GPL v3 or later.
