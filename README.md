# Course Selection and Credit Transfer System

A Laravel application for course selection, advising, transcript review, course mapping, and generating Form Transfer Nilai (FTN) documents.

## Requirements

- PHP 8.2 through 8.5 with `pdo_mysql`, `dom`, `gd`, `xml`, and `zip` enabled
- Composer
- MySQL or MariaDB
- Node.js and npm

The `gd`, `dom`, `xml`, and `zip` PHP extensions are required by the DOCX generator and its dependencies.

Laravel 12 in this project is not compatible with PHP 8.6 yet. Use PHP 8.5 or earlier; PHP 8.6 raises framework deprecations as errors during requests.

## Local setup

1. Clone the repository and open a terminal in the project directory.
2. Verify that the PHP executable in your terminal is version 8.5 or earlier:

   ```powershell
   where.exe php
   php -v
   ```

   If `php -v` shows PHP 8.6, install PHP 8.5 and put its folder before the old PHP folder in your Windows `PATH`. Open a new terminal and verify the version again. `php artisan serve` uses the terminal's PHP executable, not necessarily the PHP version used by Apache in XAMPP.
3. Install PHP dependencies:

   ```powershell
   composer install
   ```

4. Create a local environment file and generate its application key:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

5. Create a MySQL database named `course_credit_transfer`, then update the `DB_*` values in `.env` to match your local MySQL credentials. Start the MySQL service before migrating or serving the application.
6. Apply migrations. Add demo data only when needed for local testing:

   ```powershell
   php artisan migrate
   php artisan db:seed
   ```

7. Install frontend dependencies and build the assets:

   ```powershell
   npm ci
   npm run build
   ```

8. Start the Laravel development server:

   ```powershell
   php artisan serve --host=127.0.0.1 --port=8000
   ```

9. Open [http://127.0.0.1:8000](http://127.0.0.1:8000).

For frontend hot reload during development, run `npm run dev` in a separate terminal instead of relying only on the built assets.

## CSA period and university rules

Participant periods must use `Odd YYYY/YYYY` or `Even YYYY/YYYY`.

- Odd periods start on August 1 of the first year and end on January 31 of the second year.
- Even periods start on February 1 of the second year and end on July 31 of that year.

The transfer workflow selects the university rule effective on the first day of the participant's CSA period. A future rule is not treated as effective before its `valid_from` date. FTN generation is blocked when no rule covers the period start.

## Participant and transfer workflow

- Imported participants start as `active`; students can submit courses only while active. A rejected course can be submitted again without deleting the previous rejection.
- Only the Deputy Head can move an active participant to `completed`. Returning a completed participant to `active` for correction invalidates generated FTNs and resets transfer confirmation.
- Only a manually identity-checked, confirmed transcript becomes course history. Deputy Head must resolve repeated course codes before confirming; exactly one row per repeated code is counted and mapped.
- Failed grades remain in the transcript and use the applicable GTS rule, including an `E` or `F` target grade.
- Additional courses remain visible in history and the FTN as `Additional Course`, but are excluded from mapping and minimum-credit totals. The CS ratio uses all non-duplicate transcript credits, including additional courses.
- The Deputy Head works through the eight-stage Student Journey. CSA completion is independent of course review, but transcript review cannot begin until the participant is completed and all course submissions are resolved.
- Courses without prior approval require a recorded Deputy review and a separate transfer-eligibility decision. Mapping requires exactly nine unique BINUS electives totaling 20 SKS; a source course may map to multiple electives.
- Mapping and GTS conversion have separate confirmation steps. The journey is complete only after a valid FTN is generated; downloading it can be repeated.
- Reopening a completed step requires a reason and records correction history. An active correction can be moved to an earlier completed step; affected downstream confirmations are reset.
- FTNs generated before the new Journey remain downloadable as legacy records but do not mark the new Journey complete. They are not invalidated just because the new workflow is introduced.

## Tests

Run the automated test suite with the isolated PHPUnit configuration:

```powershell
php .\vendor\bin\phpunit --configuration=phpunit.xml
```

Tests force `APP_ENV=testing` and in-memory SQLite through `phpunit.xml`, even if shell database variables are set; the local MySQL database is not used by the test suite.
The FTN DOCX tests also require PHP's `zip` extension. If the DLL is installed but not enabled in `php.ini`, run PHPUnit for the current process with:

```powershell
php -d extension=php_zip.dll .\vendor\bin\phpunit --configuration=phpunit.xml
```

## Repository and data safety

- Keep `.env` local. It contains the machine-specific application key and database configuration. Commit `.env.example`, not `.env`.
- Do not commit uploaded transcripts, logs, database files, compiled views, dependency folders, or generated assets. The repository ignore files exclude these local/runtime files.
- `composer.lock` and `package-lock.json` are intentional project files; commit them so dependency versions are reproducible.
- `php artisan db:seed` inserts demo accounts and sample records. Use them only for local testing; do not use demo credentials in a deployed environment.
- For deployment, configure production secrets separately, set `APP_ENV=production` and `APP_DEBUG=false`, and do not seed demo data.
