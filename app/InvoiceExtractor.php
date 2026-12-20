<?php
/*
 * @version    1.0.0
 * @package    DataFlow Pro
 * @author     Nasim Kajal <nasimkajal@gmail.com>
 * @copyright  2026 Nasim Kajal
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace App;

use RuntimeException;

final class InvoiceExtractor
{
    public function extract(string $absolutePath, string $mime): array
    {
        $apiKey = $_ENV['OPENAI_API_KEY'] ?? '';
        
		if ($apiKey === '')
		{
            return $this->demoExtraction();
        }

        // The demo accepts PDF files. For production, consider OCR/document
        // preprocessing and human review for scanned or low-quality documents.
        $fileData = base64_encode((string) file_get_contents($absolutePath));
        $payload = [
            'model' => $_ENV['OPENAI_MODEL'] ?? 'gpt-4.1-mini',
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_file', 'filename' => 'invoice.pdf', 'file_data' => 'data:application/pdf;base64,' . $fileData],
                    ['type' => 'input_text', 'text' =>
                        'Extract invoice fields from this document. Return only a JSON object with keys: vendor_name, invoice_number, invoice_date (YYYY-MM-DD or null), due_date (YYYY-MM-DD or null), currency (3-letter code or null), subtotal, tax_amount, total_amount, line_items (array of description, quantity, unit_price, amount), notes. Use numbers for monetary values, null when unavailable. Do not guess.']
                ]
            ]],
            'text' => ['format' => ['type' => 'json_object']]
        ];

        $ch = curl_init('https://api.openai.com/v1/responses');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_TIMEOUT => 90,
        ]);
        $raw = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $http >= 400)
		{
            throw new RuntimeException('AI extraction request failed (' . $http . '): ' . ($curlError ?: substr((string)$raw, 0, 300)));
        }
		
        $response = json_decode((string)$raw, true, 512, JSON_THROW_ON_ERROR);
        $outputText = '';
        foreach (($response['output'] ?? []) as $item)
		{
            foreach (($item['content'] ?? []) as $content)
			{
                if (($content['type'] ?? '') === 'output_text') $outputText .= $content['text'] ?? '';
            }
        }
		
        if ($outputText === '') throw new RuntimeException('The AI response did not contain structured output.');
        
		$data = json_decode($outputText, true, 512, JSON_THROW_ON_ERROR);
        
		return is_array($data) ? $data : throw new RuntimeException('Invalid extraction result.');
    }

    private function demoExtraction(): array
    {
        return [
            'vendor_name' => 'Northwind Office Supplies',
            'invoice_number' => 'DEMO-2026-1042',
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'currency' => 'USD',
            'subtotal' => 250.00,
            'tax_amount' => 25.00,
            'total_amount' => 275.00,
            'line_items' => [
                ['description' => 'Office supplies (demo record)', 'quantity' => 1, 'unit_price' => 250.00, 'amount' => 250.00]
            ],
            'notes' => 'Demo mode: set OPENAI_API_KEY in .env to enable AI extraction.'
        ];
    }
}
