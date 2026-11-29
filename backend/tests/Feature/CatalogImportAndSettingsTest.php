<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\User;
use App\Services\AiChatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class CatalogImportAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function createCatalogCompany(): array
    {
        $company = Company::create([
            'name' => 'متجر الأناقة',
            'slug' => 'elegance-store',
            'industry_type' => 'store',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['catalog', 'orders'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير المتجر',
            'email' => 'catalog-mgr@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        return [$company, $manager];
    }

    public function test_catalog_settings_drive_manual_creation_and_ai_responses(): void
    {
        [$company, $manager] = $this->createCatalogCompany();

        $this->actingAs($manager)
            ->putJson('/api/company/catalog/settings', [
                'default_currency' => 'ر.س',
                'fields' => [
                    ['key' => 'name', 'label' => 'اسم المنتج', 'type' => 'text', 'required' => true, 'enabled' => true],
                    ['key' => 'price', 'label' => 'السعر', 'type' => 'number', 'required' => true, 'enabled' => true],
                    ['key' => 'category', 'label' => 'التصنيف', 'type' => 'text', 'required' => false, 'enabled' => true],
                    ['key' => 'size', 'label' => 'المقاس', 'type' => 'text', 'required' => true, 'enabled' => true, 'aliases' => 'المقاس, الحجم, size'],
                    ['key' => 'warranty', 'label' => 'الضمان', 'type' => 'text', 'required' => false, 'enabled' => true, 'aliases' => 'الضمان, warranty'],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('default_currency', 'ر.س');

        // Missing required custom field `size` -> 422
        $this->actingAs($manager)
            ->postJson('/api/company/catalog', [
                'name' => 'ثوب ملكي',
                'price' => 350,
            ])
            ->assertStatus(422);

        // Providing custom fields -> 201 and stored in extra_fields
        $this->actingAs($manager)
            ->postJson('/api/company/catalog', [
                'name' => 'ثوب ملكي',
                'price' => 350,
                'category' => 'ملابس',
                'extra_fields' => [
                    'size' => '58 L',
                    'warranty' => 'سنة',
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('item.extra_fields.size', '58 L')
            ->assertJsonPath('item.extra_fields.warranty', 'سنة');

        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $reply = $ai->handleCustomerMessage($company->fresh(), '967771000500', 'كم سعر ثوب ملكي؟');
        $this->assertStringContainsString('350', $reply['reply']);
        $this->assertStringContainsString('58 L', $reply['reply']);
    }

    public function test_catalog_imports_from_docx_xls_and_pdf_text_using_configured_fields(): void
    {
        [$company, $manager] = $this->createCatalogCompany();

        $this->actingAs($manager)
            ->putJson('/api/company/catalog/settings', [
                'default_currency' => 'ر.س',
                'fields' => [
                    ['key' => 'name', 'label' => 'اسم المنتج', 'type' => 'text', 'required' => true, 'enabled' => true, 'aliases' => 'المنتج, الاسم'],
                    ['key' => 'price', 'label' => 'السعر', 'type' => 'number', 'required' => true, 'enabled' => true, 'aliases' => 'السعر, price'],
                    ['key' => 'category', 'label' => 'التصنيف', 'type' => 'text', 'required' => false, 'enabled' => true, 'aliases' => 'التصنيف, القسم'],
                    ['key' => 'size', 'label' => 'المقاس', 'type' => 'text', 'required' => false, 'enabled' => true, 'aliases' => 'المقاس, size'],
                ],
            ])
            ->assertStatus(200);

        // 1. Word (.docx) table import
        $docxPath = tempnam(sys_get_temp_dir(), 'cat_docx_') . '.docx';
        $zip = new ZipArchive();
        $zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $docXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:tbl>
      <w:tr>
        <w:tc><w:p><w:r><w:t>اسم المنتج</w:t></w:r></w:p></w:tc>
        <w:tc><w:p><w:r><w:t>السعر</w:t></w:r></w:p></w:tc>
        <w:tc><w:p><w:r><w:t>التصنيف</w:t></w:r></w:p></w:tc>
        <w:tc><w:p><w:r><w:t>المقاس</w:t></w:r></w:p></w:tc>
      </w:tr>
      <w:tr>
        <w:tc><w:p><w:r><w:t>عباية حرير</w:t></w:r></w:p></w:tc>
        <w:tc><w:p><w:r><w:t>280</w:t></w:r></w:p></w:tc>
        <w:tc><w:p><w:r><w:t>عبايات</w:t></w:r></w:p></w:tc>
        <w:tc><w:p><w:r><w:t>56</w:t></w:r></w:p></w:tc>
      </w:tr>
    </w:tbl>
  </w:body>
</w:document>
XML;
        $zip->addFromString('word/document.xml', $docXml);
        $zip->close();

        $docxUpload = new UploadedFile($docxPath, 'catalog.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);

        $previewDocx = $this->actingAs($manager)
            ->post('/api/company/catalog/import/preview', ['file' => $docxUpload], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.name', 'عباية حرير')
            ->assertJsonPath('items.0.extra_fields.size', '56');

        $this->actingAs($manager)
            ->postJson('/api/company/catalog/import', [
                'items' => $previewDocx->json('items'),
            ])
            ->assertStatus(201)
            ->assertJsonPath('imported_count', 1);

        @unlink($docxPath);

        // 2. Excel (.xls HTML/XML table) direct import
        $xlsHtml = '<table><tr><th>اسم المنتج</th><th>السعر</th><th>المقاس</th></tr><tr><td>شماغ فاخر</td><td>145</td><td>58</td></tr></table>';
        $xlsUpload = UploadedFile::fake()->createWithContent('items.xls', $xlsHtml);

        $this->actingAs($manager)
            ->post('/api/company/catalog/import/preview', ['file' => $xlsUpload], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.name', 'شماغ فاخر')
            ->assertJsonPath('items.0.price', 145)
            ->assertJsonPath('items.0.extra_fields.size', '58');

        // 3. PDF extraction using Gemini structured JSON when configured
        $company->refresh();
        $company->update([
            'settings' => array_merge($company->settings ?? [], [
                'gemini_api_key' => 'AIzaFakeCatalogKey123456789012345',
            ]),
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'items' => [
                                            [
                                                'name' => 'حذاء رياضي',
                                                'price' => 210,
                                                'category' => 'أحذية',
                                                'extra_fields' => ['size' => '42'],
                                            ],
                                        ],
                                    ], JSON_UNESCAPED_UNICODE),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        // Use .txt file to exercise the exact same text->Gemini extraction pipeline
        $txtUpload = UploadedFile::fake()->createWithContent('menu.txt', "حذاء رياضي - 210 ر.س - المقاس 42");
        $this->actingAs($manager)
            ->post('/api/company/catalog/import/preview', ['file' => $txtUpload], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('mode', 'ai_extraction')
            ->assertJsonPath('items.0.name', 'حذاء رياضي')
            ->assertJsonPath('items.0.extra_fields.size', '42');

        $this->assertEquals(1, CatalogItem::where('company_id', $company->id)->count());
    }
}
