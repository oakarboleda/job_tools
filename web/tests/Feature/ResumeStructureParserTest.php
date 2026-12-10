<?php

namespace Tests\Feature;

use App\Services\ResumeImportException;
use App\Services\ResumeStructureParser;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResumeStructureParserTest extends TestCase
{
    private const ENDPOINT = 'https://parser.example.test/v1/chat/completions';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.resume_import.provider' => 'openai',
            'services.openai.key' => 'parser-key',
            'services.openai.base_url' => 'https://parser.example.test/v1/',
            'services.openai.model' => 'resume-parser',
        ]);
        Http::preventStrayRequests();
    }

    public function test_parses_fixture_json_into_library_rows_and_contact(): void
    {
        $fixture = file_get_contents(base_path('tests/Fixtures/profile-resume-structure.json'));
        $this->fakeResponse($fixture);
        $text = file_get_contents(base_path('tests/Fixtures/profile-resume.txt'));

        $result = app(ResumeStructureParser::class)->parse($text);

        $this->assertSame('Ada', $result['contact']['firstName']);
        $this->assertSame('Analytical Engines', $result['library']['employment'][0]['company']);
        $this->assertSame('', $result['library']['employment'][0]['documentation']);
        $this->assertSame('bullet-1', $result['library']['bulletKeywords'][0]['bulletId']);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::ENDPOINT
            && $request->hasHeader('Authorization', 'Bearer parser-key')
            && $request['model'] === 'resume-parser'
            && $request['response_format'] === ['type' => 'json_object']
            && $request['messages'][1]['content'] === $text);
    }

    public function test_rejects_a_response_with_unresolved_bullet_references(): void
    {
        $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/profile-resume-structure.json')), true);
        $fixture['bullets'][0]['employerId'] = 'nonexistent';
        $this->fakeResponse(json_encode($fixture, JSON_THROW_ON_ERROR));

        $this->expectException(ResumeImportException::class);
        $this->expectExceptionMessage('invalid or incomplete profile data');
        app(ResumeStructureParser::class)->parse('A resume.');
    }

    public function test_gemini_uses_its_own_credentials_and_returns_profile_rows(): void
    {
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions';
        config([
            'services.resume_import.provider' => 'gemini',
            'services.gemini.key' => 'gemini-test-key',
            'services.gemini.model' => 'gemini-test-model',
        ]);
        Http::fake([$endpoint => Http::response([
            'choices' => [[
                'message' => ['content' => file_get_contents(base_path('tests/Fixtures/profile-resume-structure.json'))],
                'finish_reason' => 'stop',
            ]],
        ])]);

        $result = app(ResumeStructureParser::class)->parse('Resume text for Gemini.');

        $this->assertSame('PHP', $result['library']['skills'][0]['skill']);
        Http::assertSent(fn (Request $request): bool => $request->url() === $endpoint
            && $request->hasHeader('Authorization', 'Bearer gemini-test-key')
            && $request['model'] === 'gemini-test-model'
            && $request['response_format']['type'] === 'json_schema'
            && $request['response_format']['json_schema']['schema']['properties']['skills']['type'] === 'array'
            && $request['messages'][1]['content'] === 'Resume text for Gemini.');
    }

    public function test_missing_gemini_key_reports_the_required_setting(): void
    {
        config(['services.resume_import.provider' => 'gemini', 'services.gemini.key' => null]);

        $this->expectException(ResumeImportException::class);
        $this->expectExceptionMessage('Resume import requires GEMINI_API_KEY to be configured.');
        app(ResumeStructureParser::class)->parse('A resume.');
    }

    public function test_gemini_invalid_key_error_identifies_the_setting_to_fix(): void
    {
        config(['services.resume_import.provider' => 'gemini', 'services.gemini.key' => 'invalid-test-key']);
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([[
            'error' => ['code' => 400, 'message' => 'Please pass a valid API key', 'status' => 'INVALID_ARGUMENT'],
        ]], 400)]);

        $this->expectException(ResumeImportException::class);
        $this->expectExceptionMessage('Gemini rejected the API key. Set GEMINI_API_KEY');
        app(ResumeStructureParser::class)->parse('A resume.');
    }

    private function fakeResponse(string $content): void
    {
        Http::fake([self::ENDPOINT => Http::response([
            'choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']],
        ])]);
    }
}
