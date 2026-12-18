# Course Selection and Credit Transfer System

A Laravel application for course selection, advising, transcript review, course mapping, and generating Form Transfer Nilai (FTN) documents.

## Requirements

- PHP 8.2 or newer with `pdo_mysql`, `dom`, `gd`, `xml`, and `zip` enabled
- Composer
- MySQL or MariaDB
- Node.js and npm

The `gd`, `dom`, `xml`, and `zip` PHP extensions are required by the DOCX generator and its dependencies.

## Local setup

1. Clone the repository and open a terminal in the project directory.
2. Install PHP dependencies:

   ```powershell
   composer install
   ```

3. Create a local environment file and generate its application key:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

4. Create a MySQL database named `course_credit_transfer`, then update the `DB_*` values in `.env` to match your local MySQL credentials.
5. Apply migrations. Add demo data only when needed for local testing:

   ```powershell
   php artisan migrate
   php artisan db:seed
   ```

6. Install frontend dependencies and build the assets:

   ```powershell
   npm ci
   npm run build
   ```

7. Start the Laravel development server:

   ```powershell
   php artisan serve --host=127.0.0.1 --port=8000
   ```

8. Open [http://127.0.0.1:8000](http://127.0.0.1:8000).

For frontend hot reload during development, run `npm run dev` in a separate terminal instead of relying only on the built assets.

## CSA period and university rules

Participant periods must use `Odd YYYY/YYYY` or `Even YYYY/YYYY`.

- Odd periods start on August 1 of the first year and end on January 31 of the second year.
- Even periods start on February 1 of the second year and end on July 31 of that year.

The transfer workflow selects the university rule effective on the first day of the participant's CSA period. A future rule is not treated as effective before its `valid_from` date. FTN generation is blocked when no rule covers the period start.

## Tests

Run the automated test suite with:

```powershell
php artisan test
```

Tests use the in-memory SQLite database configured in `phpunit.xml`; the local MySQL database is not used by the test suite.

## Repository and data safety

- Keep `.env` local. It contains the machine-specific application key and database configuration. Commit `.env.example`, not `.env`.
- Do not commit uploaded transcripts, logs, database files, compiled views, dependency folders, or generated assets. The repository ignore files exclude these local/runtime files.
- `composer.lock` and `package-lock.json` are intentional project files; commit them so dependency versions are reproducible.
- `php artisan db:seed` inserts demo accounts and sample records. Use them only for local testing; do not use demo credentials in a deployed environment.
- For deployment, configure production secrets separately, set `APP_ENV=production` and `APP_DEBUG=false`, and do not seed demo data.
