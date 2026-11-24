# Video Checkpoint Pro

Video Checkpoint Pro is a separate Moodle add-on for instructors and course administrators. It reads existing Video Checkpoint activity data and provides participant progress, first-attempt checkpoint analysis, and CSV exports for the selected activity and group.

## Install and use

1. Install Video Checkpoint 1.0.0-beta.3 (build 2026102400) or later on Moodle 5.2 or 5.3, with PHP OpenSSL.
2. Install the Pro ZIP under Moodle's `local/videocheckpointpro` directory. Run the Moodle upgrade.
3. Open **Site administration → Plugins → Local plugins → Video Checkpoint Pro**. Send the displayed site fingerprint to Simple Solutions and paste the signed licence you receive.
4. Open **Video Checkpoint Pro** from the course navigation. Choose an activity and group. Download either report using its CSV button.

The reports require the activity's existing reporting permission and respect Moodle's separate groups. The participant list includes actively enrolled users with the Moodle completion-report capability, including eligible participants with no playback. Checkpoint statistics use each participant's first recorded answer, breaking ties by answer ID. Pro stores site-level configuration and reads the existing Moodle records without creating separate learner records or sending reports externally.

An inactive, expired, or over-limit licence disables report and CSV access. The base plugin keeps handling playback, questions, grades and completion. Uninstalling the add-on removes its settings only.

## Trial and paid plans

One three-calendar-month trial per site. Continuing afterwards requires choosing a paid plan. Prices follow the [plan catalogue](classes/local/plans.php) and are in USD.

| Plan | Site accounts | Monthly | Annual |
| --- | ---: | ---: | ---: |
| Starter | Up to 2,000 | $10 | $100 |
| Growth | Up to 10,000 | $25 | $250 |
| Scale | Up to 25,000 | $50 | $500 |
| Enterprise | Over 25,000 | By agreement | By agreement |

Site counts include non-deleted accounts including suspended accounts and exclude Moodle's Guest account. Video Checkpoint Pro is licensed under GNU GPL v3 or later.

## Release and fulfilment

Use the existing Spatial Forum process with a separate encrypted Video Checkpoint Pro signing key and registry. See the CLI usage in `tools/issue_licence.php`. Issue paid licences after verifying the captured order, price and site association. Keep the encrypted signing key and registry off the web server and outside the repository. Include only the public verification key in the release package. Issuer tools are excluded from the installation ZIP. For isolated QA, the public key may be provided via `$CFG->local_videocheckpointpro_publickey`.

Before publication verify Moodle Marketplace seller checkout and renewal, the supported Moodle versions, separate-group restrictions and CSV access. Run `tools/qa.sh` against a Moodle checkout with Composer development dependencies and the base Video Checkpoint checkout. Rollback is uninstalling the Pro add-on while leaving the base activity and its data installed.

For a production package, the key custodian runs `bash tools/provision_key.sh PRIVATE_DIRECTORY` in an interactive terminal and adds only the resulting `public-key.pem` to the release revision. Read the key passphrase without echo and pass it to the issuer via `VCPRO_KEY_PASSPHRASE`. Build the ZIP from the reviewed revision using `git archive --format=zip --prefix=videocheckpointpro/ --output=../local_videocheckpointpro-1.0.0.zip HEAD`.

## Marketplace listing

- Name: Video Checkpoint Pro
- Component: `local_videocheckpointpro`
- Type: Local plugins
- Short description: Follow video completion, find difficult quiz checkpoints and export course reports from Moodle.
- Description: Video Checkpoint Pro adds participant progress and first-attempt checkpoint reports to existing Video Checkpoint activities. Filter by activity and Moodle group, identify participants who have yet to start, and download participant or checkpoint data as CSV. A site administrator activates a signed licence.
- Privacy: Reports read existing Moodle learner records and do not send them outside Moodle. The add-on stores site-level licence configuration. Downloaded CSV files contain the selected report data and should be handled under the site's own data policies.
