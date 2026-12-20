<?php
/*
 * @version    1.0.0
 * @package    DataFlow Pro
 * @author     Nasim Kajal <nasimkajal@gmail.com>
 * @copyright  2026 Nasim Kajal
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

require dirname(__DIR__) . '/config/bootstrap.php';

use App\InvoiceExtractor;

$action = $_GET['action'] ?? 'dashboard';
$base = dirname(__DIR__);
$maxBytes = ((int) envv('MAX_UPLOAD_MB', '10')) * 1024 * 1024;
$allowedMime = ['application/pdf' => 'pdf'];

if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST')
{
    try
	{
        if (!isset($_FILES['invoice']) || $_FILES['invoice']['error'] !== UPLOAD_ERR_OK)
		{
            throw new RuntimeException('Please choose a PDF invoice to upload.');
        }
		
        $file = $_FILES['invoice'];
        if ($file['size'] > $maxBytes) throw new RuntimeException('File exceeds the upload size limit.');
        
		$finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!isset($allowedMime[$mime])) throw new RuntimeException('Only PDF files are supported in this demo.');
        
		$stored = bin2hex(random_bytes(16)) . '.pdf';
        $target = $base . '/storage/uploads/' . $stored;
        if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('Could not store uploaded file.');

        $stmt = db()->prepare('INSERT INTO invoices (original_filename, stored_filename, mime_type, file_size, status) VALUES (?, ?, ?, ?, "uploaded")');
        $stmt->execute([basename($file['name']), $stored, $mime, (int)$file['size']]);
        $id = (int) db()->lastInsertId();
        log_event($id, 'info', 'Invoice uploaded.');

        try
		{
            $data = (new InvoiceExtractor())->extract($target, $mime);
            $date = static fn($v) => (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) ? $v : null;
            $total = is_numeric($data['total_amount'] ?? null) ? (float)$data['total_amount'] : null;
            
			$stmt = db()->prepare('UPDATE invoices SET vendor_name=?, invoice_number=?, invoice_date=?, due_date=?, currency=?, subtotal=?, tax_amount=?, total_amount=?, status=?, extraction_json=?, extraction_provider=? WHERE id=?');
            $stmt->execute([
                $data['vendor_name'] ?? null, $data['invoice_number'] ?? null, $date($data['invoice_date'] ?? null),
                $date($data['due_date'] ?? null), $data['currency'] ?? null,
                is_numeric($data['subtotal'] ?? null) ? $data['subtotal'] : null,
                is_numeric($data['tax_amount'] ?? null) ? $data['tax_amount'] : null, $total,
                ($total === null || empty($data['vendor_name']) || empty($data['invoice_number'])) ? 'needs_review' : 'processed',
                json_encode($data, JSON_THROW_ON_ERROR), envv('OPENAI_API_KEY') ? 'openai' : 'demo', $id
            ]);
			
            log_event($id, 'info', 'Extraction completed; review extracted values before using them.');
        }
		catch (Throwable $ex)
		{
            db()->prepare('UPDATE invoices SET status="failed", error_message=? WHERE id=?')->execute([$ex->getMessage(), $id]);
            log_event($id, 'error', 'Extraction failed: ' . $ex->getMessage());
        }
		
        header('Location: ?action=detail&id=' . $id); exit;
    }
	catch (Throwable $ex)
	{
        $error = $ex->getMessage();
    }
}

if ($action === 'export')
{
    $rows = db()->query('SELECT vendor_name, invoice_number, invoice_date, due_date, currency, subtotal, tax_amount, total_amount, status, created_at FROM invoices ORDER BY id DESC')->fetchAll();
    
	header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoice-export.csv"');
    $out = fopen('php://output', 'w');
    
	fputcsv($out, array_keys($rows[0] ?? ['vendor_name'=>'','invoice_number'=>'','invoice_date'=>'','due_date'=>'','currency'=>'','subtotal'=>'','tax_amount'=>'','total_amount'=>'','status'=>'','created_at'=>'']));
    
	foreach ($rows as $row) fputcsv($out, $row);
    fclose($out);
	
	exit;
}

$stats = db()->query("SELECT COUNT(*) total, SUM(status='processed') processed, SUM(status='needs_review') review, SUM(status='failed') failed, COALESCE(SUM(total_amount),0) amount FROM invoices")->fetch();
$invoices = db()->query('SELECT * FROM invoices ORDER BY id DESC LIMIT 50')->fetchAll();
$selected = null;

if ($action === 'detail')
{
    $stmt = db()->prepare('SELECT * FROM invoices WHERE id=?');
    $stmt->execute([(int)($_GET['id'] ?? 0)]);
    $selected = $stmt->fetch();
    
	if (!$selected)
	{
		http_response_code(404);
		exit('Invoice not found');
	}
}

function header_html(string $title): void { ?>
	<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($title) ?> · AI Invoice Processor</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="assets/style.css" rel="stylesheet"></head><body><nav class="navbar navbar-expand-lg navbar-dark"><div class="container"><a class="navbar-brand fw-bold" href="?">◈ AI Invoice Processor</a><span class="text-white-50 small">PHP · MySQL · AI</span></div></nav><main class="container py-4">
<?php }

function footer_html(): void { ?></main><footer class="container py-4 text-center text-secondary small">Portfolio demonstration · Verify AI-extracted data before business use.</footer><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>
<?php }

if ($action === 'detail' && $selected)
{
    header_html('Invoice detail');
    $data = json_decode($selected['extraction_json'] ?? '{}', true) ?: [];
    ?>
    
	<div class="d-flex justify-content-between align-items-center mb-4">
		<div>
			<a href="?" class="text-decoration-none">← Dashboard</a>
			<h1 class="h3 mt-2">Invoice #<?= (int)$selected['id'] ?></h1>
		</div>
		<span class="badge text-bg-<?= $selected['status']==='processed'?'success':($selected['status']==='failed'?'danger':'warning') ?>">
			<?= e($selected['status']) ?>
		</span>
	</div>
    
	<?php if ($selected['error_message']): ?>
		<div class="alert alert-danger">
			<?= e($selected['error_message']) ?>
		</div>
	<?php endif; ?>
    
	<div class="row g-3">
		<div class="col-lg-7">
			<section class="panel p-4">
				<h2 class="h5 mb-3">Extracted information</h2>
				<div class="row g-3">
					<?php foreach (['vendor_name'=>'Vendor','invoice_number'=>'Invoice number','invoice_date'=>'Invoice date','due_date'=>'Due date','currency'=>'Currency','subtotal'=>'Subtotal','tax_amount'=>'Tax','total_amount'=>'Total'] as $key=>$label): ?>
						<div class="col-md-6">
							<div class="field-label"><?= e($label) ?></div>
							<div class="fw-semibold"><?= e((string)($data[$key] ?? '—')) ?></div>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
		</div>
		<div class="col-lg-5">
			<section class="panel p-4">
				<h2 class="h5">Processing details</h2>
				<p class="mb-1">Original file: <?= e($selected['original_filename']) ?></p>
				<p class="mb-1">Size: <?= number_format($selected['file_size']/1024,1) ?> KB</p>
				<p class="mb-1">Provider: <?= e($selected['extraction_provider'] ?? '—') ?></p>
				<p class="mb-0">Uploaded: <?= e($selected['created_at']) ?></p>
				<hr/>
				<p class="small text-secondary mb-0">AI output is a suggestion, not an accounting record. Confirm amounts, dates and vendor details against the source PDF.</p>
			</section>
		</div>
	</div>
    
	<section class="panel p-4 mt-3">
		<h2 class="h5">Raw structured extraction</h2>
		<pre class="json"><?= e(json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) ?: '{}') ?></pre>
	</section>
    
	<?php footer_html();
	
	exit;
}

header_html('Dashboard');
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
	<div>
		<div class="eyebrow">DOCUMENT INTELLIGENCE</div>
		<h1 class="display-6 fw-bold mb-1">Invoice processing</h1>
		<p class="text-secondary mb-0">Turn PDF invoices into structured, searchable business data.</p>
	</div>
	
	<a href="?action=export" class="btn btn-outline-primary">↓ Export CSV</a>
</div>

<?php if (!empty($error)): ?>
	<div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
	<?php foreach ([['Total invoices',$stats['total'],'bi-file-earmark-text'],['Processed',$stats['processed']??0,'bi-check-circle'],['Needs review',$stats['review']??0,'bi-exclamation-circle'],['Failed',$stats['failed']??0,'bi-x-circle']] as $card): ?>
		<div class="col-6 col-xl-3">
			<div class="stat-card">
				<div class="text-secondary small"><?= e($card[0]) ?></div>
				<div class="display-6 fw-bold"><?= (int)$card[1] ?></div>
			</div>
		</div>
	<?php endforeach; ?>
</div>

<div class="row g-4">
	<div class="col-lg-4">
		<section class="panel p-4">
			<div class="eyebrow mb-2">NEW DOCUMENT</div>
			<h2 class="h5">Upload an invoice</h2>
			<p class="text-secondary small">PDF only · Max <?= (int)envv('MAX_UPLOAD_MB','10') ?> MB</p>
			
			<form method="post" action="?action=upload" enctype="multipart/form-data">
				<input class="form-control mb-3" type="file" name="invoice" accept="application/pdf,.pdf" required />
				<button class="btn btn-primary w-100">Upload & process</button>
			</form>
			
			<div class="mt-3 small text-secondary">
				<?= envv('OPENAI_API_KEY') ? 'AI mode enabled.' : 'Demo mode active: sample extraction will be generated. Add an API key to enable AI extraction.' ?>
			</div>
		</section>
		<section class="panel p-4 mt-3">
			<div class="eyebrow">WORKFLOW</div>
			
			<ol class="small mb-0 ps-3">
				<li>Upload PDF invoice</li>
				<li>Validate file type and size</li>
				<li>Extract structured fields</li>
				<li>Store results in MySQL</li>
				<li>Review and export CSV</li>
			</ol>
		</section>
	</div>

	<div class="col-lg-8">
		<section class="panel p-4">
			<div class="d-flex justify-content-between align-items-center mb-3">
				<h2 class="h5 mb-0">Recent invoices</h2>
				<span class="small text-secondary">Latest 50 records</span>
			</div>
			<div class="table-responsive">
				<table class="table align-middle">
					<thead>
						<tr>
							<th>Vendor / invoice</th>
							<th>Date</th>
							<th>Total</th>
							<th>Status</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php if (!$invoices): ?>
							<tr>
								<td colspan="5" class="text-center text-secondary py-4">No invoices yet. Upload a PDF to start.</td>
							</tr>
						<?php endif; ?>
						<?php foreach ($invoices as $inv): ?>
							<tr>
								<td>
									<div class="fw-semibold"><?= e($inv['vendor_name'] ?: $inv['original_filename']) ?></div>
									<div class="small text-secondary"><?= e($inv['invoice_number'] ?: 'Awaiting extraction') ?></div>
								</td>
								<td><?= e($inv['invoice_date'] ?: '—') ?></td>
								<td><?= $inv['total_amount'] !== null ? money($inv['total_amount'],$inv['currency']) : '—' ?></td>
								<td>
									<span class="badge rounded-pill text-bg-<?= $inv['status']==='processed'?'success':($inv['status']==='failed'?'danger':'warning') ?>"><?= e($inv['status']) ?></span>
								</td>
								<td>
									<a class="btn btn-sm btn-light" href="?action=detail&id=<?= (int)$inv['id'] ?>">View</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
	</div>
</div>

<?php footer_html(); ?>
