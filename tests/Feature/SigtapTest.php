<?php

require_once __DIR__ . '/../Support/DatasusTestHelpers.php';

use App\Models\Competence;
use App\Services\AuditService;
use App\Services\SigtapService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/*
| Competências bem no futuro para não colidir com dados reais do banco de teste.
| Elas são removidas com delete definitivo, que apaga tudo em cascata pelas FKs.
*/
const SIGTAP_TEST_COMPETENCES = ['209911', '209912'];

/** Monta uma linha de largura fixa em ISO-8859-1 a partir de [valor, início, tamanho]. */
function sigtapLine(array $parts): string
{
    $line = '';

    foreach ($parts as [$value, $start, $length]) {
        $line = str_pad($line, $start + $length);
        $encoded = str_pad(mb_convert_encoding((string) $value, 'ISO-8859-1', 'UTF-8'), $length);
        $line = substr($line, 0, $start) . substr($encoded, 0, $length) . substr($line, $start + $length);
    }

    return rtrim($line) . "\r\n";
}

/** Linha do tb_procedimento nas posições padrão (sem *_layout.txt). */
function sigtapProcedureLine(string $code, string $name, string $financing = '06', string $hospitalValue = '0000001234'): string
{
    return sigtapLine([
        [$code, 0, 10], [$name, 10, 250], ['M', 260, 1], ['I', 261, 1],
        ['0001', 262, 4], ['0000', 266, 4], ['0000', 270, 4], ['0000', 274, 4], ['0130', 278, 4],
        [$hospitalValue, 282, 10], ['0000000550', 292, 10], ['0000000000', 302, 10],
        [$financing, 312, 2], ['', 314, 6], ['9999', 320, 4],
    ]);
}

/** Arquivos de uma Tabela Unificada mínima, com algumas linhas incompletas de propósito. */
function sigtapBaseFiles(): array
{
    return [
        'tb_grupo.txt' => sigtapLine([['03', 0, 2], ['Procedimentos clínicos', 2, 100]]),
        'tb_sub_grupo.txt' => sigtapLine([['03', 0, 2], ['01', 2, 2], ['Consultas', 4, 100]])
            . sigtapLine([['99', 0, 2], ['01', 2, 2], ['Grupo inexistente', 4, 100]]),
        'tb_forma_organizacao.txt' => sigtapLine([['03', 0, 2], ['01', 2, 2], ['01', 4, 2], ['Consulta médica', 6, 100]]),
        'tb_financiamento.txt' => sigtapLine([['06', 0, 2], ['Média e Alta Complexidade', 2, 100]]),
        'tb_procedimento.txt' => sigtapProcedureLine('0301010013', 'CONSULTA MÉDICA EM ATENÇÃO ESPECIALIZADA')
            . sigtapProcedureLine('0301010021', 'CONSULTA SEM FINANCIAMENTO', '', 'ABC')
            . sigtapProcedureLine('', 'LINHA SEM CÓDIGO'),
        'tb_cid.txt' => sigtapLine([['A150', 0, 4], ['Tuberculose pulmonar, com confirmação', 4, 100], ['0', 104, 1], ['I', 105, 1], ['N', 106, 1], ['0000', 107, 4]]),
        'rl_procedimento_cid.txt' => sigtapLine([['0301010013', 0, 10], ['A150', 10, 4], ['S', 14, 1]])
            . sigtapLine([['0301010013', 0, 10], ['Z999', 10, 4], ['N', 14, 1]]),
    ];
}

function sigtapZip(string $competence, array $files): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sigtap_') . '.zip';

    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString('TabelaUnificada/' . $name, $content);
    }
    $zip->close();

    return new UploadedFile($path, "TabelaUnificada_{$competence}_v2612101500.zip", 'application/zip', null, true);
}

/** Importa uma competência pela rota e devolve o id criado. */
function sigtapImportAs($actor, string $competence): int
{
    return (int) datasusRequest(datasusActingAs($actor), 'SigtapController@process', [], [
        'file' => sigtapZip($competence, sigtapBaseFiles()),
    ])->assertCreated()->json('report.competence_id');
}

function sigtapCleanup(): void
{
    DB::table('competences')->whereIn('name', SIGTAP_TEST_COMPETENCES)->delete();
}

describe('Rotas do SIGTAP da api.datasus', function () {
    beforeEach(function () {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        sigtapCleanup();

        $this->previousCurrentId = DB::table('competences')->where('is_current', true)->whereNull('deleted_at')->value('id');
        $this->trackedUserIds = [];

        $this->module = datasusModule();
        $this->permissions = [
            'list'   => datasusPermission('datasus/sigtap listar'),
            'import' => datasusPermission('datasus/sigtap importar'),
            'update' => datasusPermission('datasus/sigtap atualizar'),
        ];

        $this->actor = datasusUser(['module_id' => $this->module->id]);
        $this->trackedUserIds[] = $this->actor->id;
        $this->actor->givePermissionTo(array_map(fn ($p) => $p->name, $this->permissions));
    });

    afterEach(function () {
        sigtapCleanup();

        // Devolve a vigência para a competência que era a vigente antes do teste.
        if ($this->previousCurrentId && ! DB::table('competences')->where('is_current', true)->whereNull('deleted_at')->exists()) {
            DB::table('competences')->where('id', $this->previousCurrentId)->update(['is_current' => true]);
        }

        datasusCleanupUsers($this->trackedUserIds);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    });

    it('bloqueia acesso com 400 quando /api/auth/me falha', function () {
        datasusFailAuthApi();

        datasusRequest($this->withToken('invalid-token'), 'SigtapController@getCompetences')->assertStatus(400);
    });

    it('bloqueia acesso com 403 quando o usuário não tem permissão', function () {
        $restricted = datasusUser();
        $this->trackedUserIds[] = $restricted->id;

        datasusRequest(datasusActingAs($restricted), 'SigtapController@getCompetences')->assertForbidden();
        datasusRequest(datasusActingAs($restricted), 'SigtapController@process', [], [
            'file' => sigtapZip('209912', sigtapBaseFiles()),
        ])->assertForbidden();

        expect(DB::table('competences')->where('name', '209912')->exists())->toBeFalse();

        $competenceId = sigtapImportAs($this->actor, '209912');
        datasusRequest(datasusActingAs($restricted), 'SigtapController@currentCompetence', ['id' => $competenceId])
            ->assertForbidden();

        // 209912 continua vigente: a troca não aconteceu.
        expect((bool) DB::table('competences')->where('id', $competenceId)->value('is_current'))->toBeTrue();
    });

    it('valida o arquivo enviado na importação', function () {
        datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [
            'file' => UploadedFile::fake()->create('tabela.pdf', 10, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['file']);
    });

    it('recusa zip sem os arquivos obrigatórios com mensagem clara', function () {
        datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [
            'file' => sigtapZip('209912', ['tb_grupo.txt' => sigtapBaseFiles()['tb_grupo.txt']]),
        ])
            ->assertUnprocessable()
            ->assertJsonFragment(['message' => 'O arquivo não parece ser uma Tabela Unificada do SIGTAP completa. Arquivos obrigatórios ausentes: tb_sub_grupo.txt, tb_forma_organizacao.txt, tb_procedimento.txt.']);

        expect(DB::table('competences')->where('name', '209912')->exists())->toBeFalse();
    });

    it('importa a competência, vira a vigente e aparece na listagem de competências', function () {
        $response = datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [
            'file' => sigtapZip('209912', sigtapBaseFiles()),
        ])->assertCreated()->assertJsonPath('message', 'Competência 209912 importada com sucesso.');

        expect($response->json('report.is_current'))->toBeTrue()
            ->and($response->json('report.files')['tb_procedimento.txt']['inserted'])->toBe(2)
            ->and($response->json('report.files')['tb_procedimento.txt']['skipped'])->toBe(1)
            ->and($response->json('report.missing_files'))->toContain('tb_tuss.txt');

        $competence = Competence::where('name', '209912')->firstOrFail();
        expect((bool) $competence->is_current)->toBeTrue();
        expect(DB::table('competences')->where('is_current', true)->whereNull('deleted_at')->count())->toBe(1);

        $competenceIds = collect(
            datasusRequest(datasusActingAs($this->actor), 'SigtapController@getCompetences')->assertOk()->json()
        )->pluck('id');
        expect($competenceIds)->toContain($competence->id);

        $procedure = DB::table('procedures')
            ->where('competence_id', $competence->id)
            ->where('code', '0301010013')
            ->first();

        expect($procedure)->not->toBeNull()
            ->and($procedure->name)->toBe('CONSULTA MÉDICA EM ATENÇÃO ESPECIALIZADA')
            ->and(DB::table('groups')->where('id', $procedure->group_id)->value('code'))->toBe('03')
            ->and(DB::table('financings')->where('id', $procedure->financing_id)->value('code'))->toBe('06');
    });

    it('recusa reimportar a mesma competência', function () {
        datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [
            'file' => sigtapZip('209912', sigtapBaseFiles()),
        ])->assertCreated();

        datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [
            'file' => sigtapZip('209912', sigtapBaseFiles()),
        ])->assertUnprocessable()->assertJsonPath('message', 'A competência 209912 já foi importada.');

        expect(DB::table('competences')->where('name', '209912')->count())->toBe(1);
    });

    it('a última competência importada vira a única vigente, mesmo sendo mais antiga', function () {
        datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [
            'file' => sigtapZip('209912', sigtapBaseFiles()),
        ])->assertCreated()->assertJsonPath('report.is_current', true);

        datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [
            'file' => sigtapZip('209911', sigtapBaseFiles()),
        ])->assertCreated()->assertJsonPath('report.is_current', true);

        expect(DB::table('competences')->whereIn('name', SIGTAP_TEST_COMPETENCES)->pluck('is_current', 'name')->map(fn ($v) => (bool) $v)->all())
            ->toEqual(['209911' => true, '209912' => false]);

        expect(DB::table('competences')->where('is_current', true)->whereNull('deleted_at')->count())->toBe(1);
    });

    it('torna vigente uma competência e todas as outras passam a is_current = false', function () {
        $olderId = sigtapImportAs($this->actor, '209912');
        $newestId = sigtapImportAs($this->actor, '209911');

        // A última importada (209911) é a vigente; 209912 ficou false.
        expect((bool) DB::table('competences')->where('id', $olderId)->value('is_current'))->toBeFalse();

        datasusRequest(datasusActingAs($this->actor), 'SigtapController@currentCompetence', ['id' => $olderId])
            ->assertOk()
            ->assertJsonPath('message', 'Competência 209912 definida como vigente.')
            ->assertJsonPath('competence.id', $olderId)
            ->assertJsonPath('competence.is_current', true);

        expect((bool) DB::table('competences')->where('id', $olderId)->value('is_current'))->toBeTrue()
            ->and((bool) DB::table('competences')->where('id', $newestId)->value('is_current'))->toBeFalse()
            ->and(DB::table('competences')->where('is_current', true)->count())->toBe(1)
            ->and(DB::table('competences')->where('is_current', true)->value('id'))->toBe($olderId);

        $listed = collect(
            datasusRequest(datasusActingAs($this->actor), 'SigtapController@getCompetences')->assertOk()->json()
        )->keyBy('id');
        expect((bool) $listed[$olderId]['is_current'])->toBeTrue()
            ->and((bool) $listed[$newestId]['is_current'])->toBeFalse();
    });

    it('recusa com 422 tornar vigente a competência que já é a vigente', function () {
        $competenceId = sigtapImportAs($this->actor, '209912');

        datasusRequest(datasusActingAs($this->actor), 'SigtapController@currentCompetence', ['id' => $competenceId])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A competência 209912 já é a vigente.');

        expect(DB::table('competences')->where('is_current', true)->count())->toBe(1);
    });

    it('responde 404 quando a competência não existe', function () {
        $missingId = ((int) DB::table('competences')->max('id')) + 1000;

        datasusRequest(datasusActingAs($this->actor), 'SigtapController@currentCompetence', ['id' => $missingId])
            ->assertNotFound()
            ->assertJsonPath('message', 'Competência não encontrada.');
    });

    it('recusa quando o nome do arquivo diverge da competência dos dados', function () {
        $files = sigtapBaseFiles();
        $files['tb_procedimento_layout.txt'] = "Coluna,Tamanho,Inicio,Fim,Tipo\r\n"
            . "CO_PROCEDIMENTO,10,1,10,VARCHAR2\r\n"
            . "DT_COMPETENCIA,6,331,336,CHAR\r\n";
        $files['tb_procedimento.txt'] = sigtapLine([['0301010013', 0, 10], ['CONSULTA', 10, 250], ['209911', 330, 6]]);

        datasusRequest(datasusActingAs($this->actor), 'SigtapController@process', [], [
            'file' => sigtapZip('209912', $files),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O nome do arquivo indica a competência 209912, mas os dados são da competência 209911.');

        expect(DB::table('competences')->whereIn('name', SIGTAP_TEST_COMPETENCES)->exists())->toBeFalse();
    });
});

describe('SigtapService (importação defensiva)', function () {
    beforeEach(function () {
        sigtapCleanup();
        $this->previousCurrentId = DB::table('competences')->where('is_current', true)->whereNull('deleted_at')->value('id');

        $this->auditMock = $this->mock(AuditService::class);
        $this->auditMock->shouldReceive('log')->andReturnNull();

        $this->service = new SigtapService($this->auditMock);
    });

    afterEach(function () {
        sigtapCleanup();

        if ($this->previousCurrentId && ! DB::table('competences')->where('is_current', true)->whereNull('deleted_at')->exists()) {
            DB::table('competences')->where('id', $this->previousCurrentId)->update(['is_current' => true]);
        }
    });

    it('grava o que é válido, descarta o incompleto e relata o motivo por arquivo', function () {
        $report = $this->service->importCompetence(sigtapZip('209912', sigtapBaseFiles()));
        $files = $report['files'];

        expect($files['tb_sub_grupo.txt'])->toMatchArray(['read' => 2, 'inserted' => 1, 'skipped' => 1])
            ->and($files['tb_sub_grupo.txt']['notes'])->toHaveKey('grupo não encontrado')
            ->and($files['tb_procedimento.txt']['notes'])->toHaveKey('código do procedimento ausente')
            ->and($files['rl_procedimento_cid.txt'])->toMatchArray(['inserted' => 1, 'skipped' => 1])
            ->and($files['rl_procedimento_cid.txt']['notes'])->toHaveKey('CID não encontrado')
            ->and($files['tb_procedimento.txt']['layout'])->toBe('posições padrão');

        $procedures = DB::table('procedures')
            ->where('competence_id', $report['competence_id'])
            ->get()
            ->keyBy('code');

        expect((string) $procedures['0301010013']->hospital_procedure_value)->toBe('12.34')
            ->and((string) $procedures['0301010013']->outpatient_procedure_value)->toBe('5.50')
            ->and($procedures['0301010013']->name)->toBe('CONSULTA MÉDICA EM ATENÇÃO ESPECIALIZADA')
            ->and((string) $procedures['0301010021']->hospital_procedure_value)->toBe('0.00')
            ->and($procedures['0301010021']->financing_id)->toBeNull();

        expect(DB::table('cids')->where('competence_id', $report['competence_id'])->value('name'))
            ->toBe('Tuberculose pulmonar, com confirmação');

        expect((bool) DB::table('procedure_cids')
            ->where('procedure_id', $procedures['0301010013']->id)
            ->value('is_main'))->toBeTrue();
    });

    it('desfaz tudo, inclusive a competência, quando nenhum procedimento é válido', function () {
        $files = sigtapBaseFiles();
        $files['tb_procedimento.txt'] = sigtapProcedureLine('', 'SEM CÓDIGO');

        expect(fn () => $this->service->importCompetence(sigtapZip('209912', $files)))
            ->toThrow(DomainException::class, 'Nenhum procedimento válido');

        expect(DB::table('competences')->where('name', '209912')->exists())->toBeFalse();
    });

    it('setCurrentCompetence troca a vigente, devolve o model atualizado e registra a auditoria', function () {
        $older = $this->service->importCompetence(sigtapZip('209912', sigtapBaseFiles()));
        $newest = $this->service->importCompetence(sigtapZip('209911', sigtapBaseFiles()));

        $competence = $this->service->setCurrentCompetence($older['competence_id']);

        expect((bool) $competence->is_current)->toBeTrue()
            ->and($competence->id)->toBe($older['competence_id'])
            ->and((bool) DB::table('competences')->where('id', $newest['competence_id'])->value('is_current'))->toBeFalse()
            ->and(DB::table('competences')->where('is_current', true)->count())->toBe(1);

        $this->auditMock->shouldHaveReceived('log')->with(
            'currentSigtapCompetence',
            Mockery::on(fn (array $data) => $data['competence'] === '209912'
                && $data['competence_id'] === $older['competence_id']
                && $data['previous_competence_id'] === $newest['competence_id']),
            null
        )->once();
    });

    it('setCurrentCompetence lança ModelNotFoundException para id inexistente e DomainException se já for vigente', function () {
        $missingId = ((int) DB::table('competences')->max('id')) + 1000;

        expect(fn () => $this->service->setCurrentCompetence($missingId))
            ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $report = $this->service->importCompetence(sigtapZip('209912', sigtapBaseFiles()));

        expect(fn () => $this->service->setCurrentCompetence($report['competence_id']))
            ->toThrow(DomainException::class, 'A competência 209912 já é a vigente.');
    });
});
