# AI Invoice Processor

A portfolio-ready MVP demonstrating AI-assisted invoice extraction with **PHP 8.3, MySQL 8, Bootstrap 5 and the OpenAI Responses API**.

## Features

- PDF upload with MIME and size validation
- AI extraction of vendor, invoice number, dates, currency, totals and line items
- Demo mode without an API key (clearly labeled sample data)
- MySQL persistence and processing logs
- Invoice detail page with structured JSON
- CSV export
- Review status when important fields are missing
- Prepared SQL statements and randomized stored filenames

## Requirements

- PHP 8.2+ (PHP 8.3 recommended)
- MySQL 8+
- Composer
- PHP extensions: `curl`, `fileinfo`, `pdo_mysql`
- OpenAI API key for live extraction (optional for demo mode)

## Setup

1. Create a database and import the schema:

   ```bash
   mysql -u root -p < database/schema.sql
   ```

2. Install dependencies:

   ```bash
   composer install
   ```

3. Copy `.env.example` to `.env` and configure database credentials.

4. To enable live AI extraction, set `OPENAI_API_KEY` in `.env`. Never commit this file.

5. Ensure `storage/uploads` and `storage/logs` are writable by the PHP process.

6. Start the local server:

   ```bash
   composer serve
   ```

7. Open `http://localhost:8000`.

## Demo mode

Without `OPENAI_API_KEY`, the app returns a clearly marked sample extraction after a PDF is uploaded. This lets reviewers explore the workflow without spending API credits.

## AI extraction

The extractor sends the uploaded PDF to the OpenAI Responses API as an `input_file`, asks for a strict JSON object and parses the structured output. The model is configurable with `OPENAI_MODEL`.

**Important:** model output can be wrong. This project deliberately displays a review warning. Never use extracted financial values for payment, tax or accounting decisions without human verification.

## Security and production hardening

This is a demonstration MVP, not a production accounting system. Before production use, add:

- Authentication, authorization and tenant isolation
- CSRF protection and rate limiting
- Private object storage and malware scanning
- Queue-based processing for large files
- Retention/deletion policies and encrypted backups
- Audit trails for human edits
- Stronger PDF content validation and OCR for scanned PDFs
- Token/cost limits, retries and monitoring
- A review/edit workflow before marking invoices approved

Uploaded files are stored outside the public web root. Do not expose the `storage` directory through the web server.

## Suggested portfolio description

**AI Invoice & Document Processing System**

Built a PHP 8.3 and MySQL application that accepts PDF invoices, extracts structured financial information through an AI API, validates key fields, stores results and exports processed records to CSV. Implemented secure upload checks, demo mode, processing logs and a review-first workflow to account for AI extraction uncertainty.

## Project structure

```text
app/                 AI extraction service
config/              Environment and database bootstrap
database/            MySQL schema
public/              Web entry point and assets
storage/uploads/     Private uploaded PDFs
storage/logs/        Reserved application logs
```
