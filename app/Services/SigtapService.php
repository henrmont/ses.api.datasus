<?php

namespace App\Services;

use App\Models\Competence;
use DomainException;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use ZipArchive;

class SigtapService
{
    private const CHUNK_SIZE = 1000;
    private const MAX_STRING_LENGTH = 255;

    /**
     * Sem estes arquivos não há hierarquia de procedimentos: a importação é recusada.
     * Os demais são opcionais: se faltarem, a importação segue e o relatório avisa.
     */
    private const REQUIRED_FILES = [
        'tb_grupo.txt',
        'tb_sub_grupo.txt',
        'tb_forma_organizacao.txt',
        'tb_procedimento.txt',
    ];

    /**
     * Layout de cada arquivo: campo => [coluna no *_layout.txt do SIGTAP, início (base 0), tamanho].
     * As posições são usadas só quando o zip não traz o layout ou ele não tem a coluna.
     */
    private const LAYOUTS = [
        'tb_grupo.txt' => [
            'code' => ['CO_GRUPO', 0, 2],
            'name' => ['NO_GRUPO', 2, 100],
        ],
        'tb_sub_grupo.txt' => [
            'group_code'    => ['CO_GRUPO', 0, 2],
            'subgroup_code' => ['CO_SUB_GRUPO', 2, 2],
            'name'          => ['NO_SUB_GRUPO', 4, 100],
        ],
        'tb_forma_organizacao.txt' => [
            'group_code'    => ['CO_GRUPO', 0, 2],
            'subgroup_code' => ['CO_SUB_GRUPO', 2, 2],
            'form_code'     => ['CO_FORMA_ORGANIZACAO', 4, 2],
            'name'          => ['NO_FORMA_ORGANIZACAO', 6, 100],
        ],
        'tb_financiamento.txt' => [
            'code' => ['CO_FINANCIAMENTO', 0, 2],
            'name' => ['NO_FINANCIAMENTO', 2, 100],
        ],
        'tb_rubrica.txt' => [
            'code' => ['CO_RUBRICA', 0, 6],
            'name' => ['NO_RUBRICA', 6, 100],
        ],
        'tb_procedimento.txt' => [
            'code'                         => ['CO_PROCEDIMENTO', 0, 10],
            'name'                         => ['NO_PROCEDIMENTO', 10, 250],
            'complexity'                   => ['TP_COMPLEXIDADE', 260, 1],
            'gender'                       => ['TP_SEXO', 261, 1],
            'max_execution'                => ['QT_MAXIMA_EXECUCAO', 262, 4],
            'days_of_stay'                 => ['QT_DIAS_PERMANENCIA', 266, 4],
            'points'                       => ['QT_PONTOS', 270, 4],
            'min_age'                      => ['VL_IDADE_MINIMA', 274, 4],
            'max_age'                      => ['VL_IDADE_MAXIMA', 278, 4],
            'hospital_procedure_value'     => ['VL_SH', 282, 10],
            'outpatient_procedure_value'   => ['VL_SA', 292, 10],
            'profissional_procedure_value' => ['VL_SP', 302, 10],
            'financing_code'               => ['CO_FINANCIAMENTO', 312, 2],
            'heading_code'                 => ['CO_RUBRICA', 314, 6],
            'time_of_stay'                 => ['QT_TEMPO_PERMANENCIA', 320, 4],
        ],
        'tb_modalidade.txt' => [
            'code' => ['CO_MODALIDADE', 0, 2],
            'name' => ['NO_MODALIDADE', 2, 100],
        ],
        'tb_cid.txt' => [
            'code'              => ['CO_CID', 0, 4],
            'name'              => ['NO_CID', 4, 100],
            'grievance'         => ['TP_AGRAVO', 104, 1],
            'gender'            => ['TP_SEXO', 105, 1],
            'stadium'           => ['TP_ESTADIO', 106, 1],
            'irradiated_fields' => ['VL_CAMPOS_IRRADIADOS', 107, 4],
        ],
        'tb_tipo_leito.txt' => [
            'code' => ['CO_TIPO_LEITO', 0, 2],
            'name' => ['NO_TIPO_LEITO', 2, 60],
        ],
        'tb_regra_condicionada.txt' => [
            'code'        => ['CO_REGRA_CONDICIONADA', 0, 4],
            'name'        => ['NO_REGRA_CONDICIONADA', 4, 150],
            'description' => ['DS_REGRA_CONDICIONADA', 154, 4000],
        ],
        'tb_detalhe.txt' => [
            'code' => ['CO_DETALHE', 0, 3],
            'name' => ['NO_DETALHE', 3, 100],
        ],
        'tb_descricao_detalhe.txt' => [
            'detail_code' => ['CO_DETALHE', 0, 3],
            'description' => ['DS_DETALHE', 3, 4000],
        ],
        'tb_habilitacao.txt' => [
            'code' => ['CO_HABILITACAO', 0, 4],
            'name' => ['NO_HABILITACAO', 4, 150],
        ],
        'tb_grupo_habilitacao.txt' => [
            'code'        => ['NU_GRUPO_HABILITACAO', 0, 4],
            'name'        => ['NO_GRUPO_HABILITACAO', 4, 20],
            'description' => ['DS_GRUPO_HABILITACAO', 24, 250],
        ],
        'tb_rede_atencao.txt' => [
            'code' => ['CO_REDE_ATENCAO', 0, 3],
            'name' => ['NO_REDE_ATENCAO', 3, 50],
        ],
        'tb_componente_rede.txt' => [
            'code'                   => ['CO_COMPONENTE_REDE', 0, 10],
            'name'                   => ['NO_COMPONENTE_REDE', 10, 150],
            'attention_network_code' => ['CO_REDE_ATENCAO', 160, 3],
        ],
        'tb_ocupacao.txt' => [
            'code' => ['CO_OCUPACAO', 0, 6],
            'name' => ['NO_OCUPACAO', 6, 150],
        ],
        'tb_registro.txt' => [
            'code' => ['CO_REGISTRO', 0, 2],
            'name' => ['NO_REGISTRO', 2, 50],
        ],
        'tb_renases.txt' => [
            'code' => ['CO_RENASES', 0, 10],
            'name' => ['NO_RENASES', 10, 150],
        ],
        'tb_servico.txt' => [
            'code' => ['CO_SERVICO', 0, 3],
            'name' => ['NO_SERVICO', 3, 120],
        ],
        'tb_servico_classificacao.txt' => [
            'service_code' => ['CO_SERVICO', 0, 3],
            'code'         => ['CO_CLASSIFICACAO', 3, 3],
            'name'         => ['NO_CLASSIFICACAO', 6, 150],
        ],
        'tb_sia_sih.txt' => [
            'code' => ['CO_PROCEDIMENTO_SIA_SIH', 0, 10],
            'name' => ['NO_PROCEDIMENTO_SIA_SIH', 10, 100],
            'type' => ['TP_PROCEDIMENTO', 110, 1],
        ],
        'tb_tuss.txt' => [
            'code' => ['CO_TUSS', 0, 10],
            'name' => ['NO_TUSS', 10, 450],
        ],
        'tb_descricao.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'description'    => ['DS_PROCEDIMENTO', 10, 4000],
        ],
        'rl_procedimento_modalidade.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'modality_code'  => ['CO_MODALIDADE', 10, 2],
        ],
        'rl_procedimento_cid.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'cid_code'       => ['CO_CID', 10, 4],
            'main'           => ['ST_PRINCIPAL', 14, 1],
        ],
        'rl_procedimento_leito.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'bed_type_code'  => ['CO_TIPO_LEITO', 10, 2],
        ],
        'rl_procedimento_regra_cond.txt' => [
            'procedure_code'        => ['CO_PROCEDIMENTO', 0, 10],
            'conditioned_rule_code' => ['CO_REGRA_CONDICIONADA', 10, 4],
        ],
        'rl_procedimento_detalhe.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'detail_code'    => ['CO_DETALHE', 10, 3],
        ],
        'rl_procedimento_habilitacao.txt' => [
            'procedure_code'     => ['CO_PROCEDIMENTO', 0, 10],
            'license_code'       => ['CO_HABILITACAO', 10, 4],
            'license_group_code' => ['NU_GRUPO_HABILITACAO', 14, 4],
        ],
        'rl_procedimento_comp_rede.txt' => [
            'procedure_code'         => ['CO_PROCEDIMENTO', 0, 10],
            'network_component_code' => ['CO_COMPONENTE_REDE', 10, 10],
        ],
        'rl_procedimento_ocupacao.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'ocupation_code' => ['CO_OCUPACAO', 10, 6],
        ],
        'rl_procedimento_registro.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'register_code'  => ['CO_REGISTRO', 10, 2],
        ],
        'rl_procedimento_renases.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'renases_code'   => ['CO_RENASES', 10, 10],
        ],
        'rl_procedimento_servico.txt' => [
            'procedure_code'              => ['CO_PROCEDIMENTO', 0, 10],
            'service_code'                => ['CO_SERVICO', 10, 3],
            'service_classification_code' => ['CO_CLASSIFICACAO', 13, 3],
        ],
        'rl_procedimento_sia_sih.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'sia_sih_code'   => ['CO_PROCEDIMENTO_SIA_SIH', 10, 10],
            'type'           => ['TP_PROCEDIMENTO', 20, 1],
        ],
        'rl_procedimento_tuss.txt' => [
            'procedure_code' => ['CO_PROCEDIMENTO', 0, 10],
            'tuss_code'      => ['CO_TUSS', 10, 10],
        ],
        'rl_procedimento_compativel.txt' => [
            'procedure_code'            => ['CO_PROCEDIMENTO_PRINCIPAL', 0, 10],
            'register_code'             => ['CO_REGISTRO_PRINCIPAL', 10, 2],
            'compatible_procedure_code' => ['CO_PROCEDIMENTO_COMPATIVEL', 12, 10],
            'compatible_register_code'  => ['CO_REGISTRO_COMPATIVEL', 22, 2],
            'type'                      => ['TP_COMPATIBILIDADE', 24, 1],
            'amount'                    => ['QT_PERMITIDA', 25, 4],
        ],
        'rl_procedimento_incremento.txt' => [
            'procedure_code'                          => ['CO_PROCEDIMENTO', 0, 10],
            'license_code'                            => ['CO_HABILITACAO', 10, 4],
            'hospital_percentage_procedure_value'     => ['VL_PERCENTUAL_SH', 14, 7],
            'outpatient_percentage_procedure_value'   => ['VL_PERCENTUAL_SA', 21, 7],
            'profissional_percentage_procedure_value' => ['VL_PERCENTUAL_SP', 28, 7],
        ],
        'rl_procedimento_origem.txt' => [
            'procedure_code'        => ['CO_PROCEDIMENTO', 0, 10],
            'origin_procedure_code' => ['CO_PROCEDIMENTO_ORIGEM', 10, 10],
        ],
        'rl_excecao_compatibilidade.txt' => [
            'restriction_procedure_code' => ['CO_PROCEDIMENTO_RESTRICAO', 0, 10],
            'procedure_code'             => ['CO_PROCEDIMENTO_PRINCIPAL', 10, 10],
            'register_code'              => ['CO_REGISTRO_PRINCIPAL', 20, 2],
            'compatible_procedure_code'  => ['CO_PROCEDIMENTO_COMPATIVEL', 22, 10],
            'compatible_register_code'   => ['CO_REGISTRO_COMPATIVEL', 32, 2],
            'type'                       => ['TP_COMPATIBILIDADE', 34, 1],
        ],
    ];

    private ?ZipArchive $zip = null;

    /** @var array<string, string> nome do arquivo em minúsculas => nome real dentro do zip */
    private array $entries = [];

    /** @var array<string, array<string, array{0:int,1:int}>> cache dos *_layout.txt já lidos */
    private array $layouts = [];

    /** @var array<string, array<string, int>> mapas código => id por tabela da competência */
    private array $maps = [];

    private array $report = [];
    private ?int $competenceId = null;
    private string $now = '';

    public function __construct(
        protected AuditService $auditService
    ) {}

    private function datasus(): Connection
    {
        return DB::connection();
    }

    /*
    |--------------------------------------------------------------------------
    | Consultas
    |--------------------------------------------------------------------------
    */

    public function getCompetences(): Collection
    {
        return Competence::query()
            ->orderByDesc('name')
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Vigência
    |--------------------------------------------------------------------------
    */

    /**
     * Torna a competência informada a única vigente: todas as outras passam a is_current = false.
     *
     * @throws ModelNotFoundException quando a competência não existe (ou foi excluída).
     * @throws DomainException quando a competência já é a vigente.
     */
    public function setCurrentCompetence(Competence $competence, ?Request $request = null): Competence
    {
        if ($competence === null) {
            throw (new ModelNotFoundException())->setModel(Competence::class, [$competence->id]);
        }

        if ((bool) $competence->is_current) {
            throw new DomainException("A competência {$competence->name} já é a vigente.");
        }

        try {
            $previousId = $this->datasus()->transaction(function () use ($competence) {
                // Trava as linhas para duas trocas simultâneas não baterem no índice único parcial.
                $this->datasus()->table('competences')->lockForUpdate()->get(['id']);

                $previousId = $this->datasus()
                    ->table('competences')
                    ->where('is_current', true)
                    ->value('id');

                $this->makeCurrentCompetence($competence->id, now()->toDateTimeString());

                return $previousId;
            });
        } catch (Throwable $e) {
            Log::error('Erro ao definir a competência SIGTAP vigente: ' . $e->getMessage(), [
                'actor_id'      => auth()->id(),
                'ip'            => $request?->ip(),
                'competence_id' => $competence->id,
                'trace'         => $e->getTraceAsString(),
            ]);

            throw $e;
        }

        $this->auditService->log('currentSigtapCompetence', [
            'competence'             => $competence->name,
            'competence_id'          => $competence->id,
            'previous_competence_id' => $previousId !== null ? (int) $previousId : null,
        ], $request);

        return $competence->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | Importação
    |--------------------------------------------------------------------------
    */

    /**
     * Importa o zip da Tabela Unificada (SIGTAP) como uma nova competência.
     * Tudo roda numa única transação: ou a competência entra inteira, ou nada entra.
     *
     * @throws DomainException quando o arquivo não pode ser importado (mensagem pronta para o usuário).
     */
    public function importCompetence(UploadedFile $file, ?Request $request = null): array
    {
        set_time_limit(0);
        $startedAt = microtime(true);
        $this->resetState();

        $this->openZip($file);

        try {
            $this->ensureRequiredFiles();

            $competenceName = $this->resolveCompetenceName($file->getClientOriginalName());
            $this->report['competence'] = $competenceName;

            $alreadyImported = $this->datasus()
                ->table('competences')
                ->where('name', $competenceName)
                ->exists();

            if ($alreadyImported) {
                throw new DomainException("A competência {$competenceName} já foi importada.");
            }

            $this->datasus()->transaction(function () use ($competenceName) {
                $this->competenceId = $this->datasus()
                    ->table('competences')
                    ->insertGetId([
                        'name'       => $competenceName,
                        // Entra como não vigente (o default da coluna é true) e só é marcada
                        // como vigente no fim, depois de desmarcar as outras.
                        'is_current' => false,
                        'created_at' => $this->now,
                        'updated_at' => $this->now,
                    ]);

                $this->importCatalogs();
                $this->importDescriptions();
                $this->importRelations();

                if (($this->report['files']['tb_procedimento.txt']['inserted'] ?? 0) === 0) {
                    throw new DomainException('Nenhum procedimento válido foi encontrado no arquivo tb_procedimento.txt.');
                }

                $this->makeCurrentCompetence($this->competenceId, $this->now);
            });

            $this->report['competence_id'] = $this->competenceId;
            $this->report['is_current'] = true;
            $this->report['duration_seconds'] = round(microtime(true) - $startedAt, 1);
            $this->report['totals'] = $this->totals();

            $this->auditService->log('importSigtap', [
                'competence'       => $competenceName,
                'competence_id'    => $this->competenceId,
                'is_current'       => true,
                'duration_seconds' => $this->report['duration_seconds'],
                'totals'           => $this->report['totals'],
                'missing_files'    => $this->report['missing_files'],
                'files'            => $this->report['files'],
            ], $request);

            return $this->report;
        } catch (DomainException $e) {
            Log::warning('Importação SIGTAP recusada: ' . $e->getMessage(), [
                'actor_id' => auth()->id(),
                'file'     => $file->getClientOriginalName(),
            ]);

            throw $e;
        } catch (Throwable $e) {
            Log::error('Erro ao importar competência SIGTAP: ' . $e->getMessage(), [
                'actor_id' => auth()->id(),
                'ip'       => $request?->ip(),
                'file'     => $file->getClientOriginalName(),
                'report'   => $this->report,
                'trace'    => $e->getTraceAsString(),
            ]);

            throw $e;
        } finally {
            $this->zip?->close();
            $this->zip = null;
        }
    }

    private function importCatalogs(): void
    {
        $this->importSimpleCatalog('tb_grupo.txt', 'groups');
        $this->maps['groups'] = $this->loadMap('groups');

        $this->importFile('tb_sub_grupo.txt', 'subgroups', function (array $row) {
            if ($row['group_code'] === null || $row['subgroup_code'] === null) {
                return 'código do grupo ou subgrupo ausente';
            }

            $groupId = $this->id('groups', $row['group_code']);
            if ($groupId === null) {
                return 'grupo não encontrado';
            }

            return [
                'competence_id' => $this->competenceId,
                'group_id'      => $groupId,
                'code'          => $row['group_code'] . $row['subgroup_code'],
                'name'          => $this->text('tb_sub_grupo.txt', $row['name']),
            ];
        });
        $this->maps['subgroups'] = $this->loadMap('subgroups');

        $this->importFile('tb_forma_organizacao.txt', 'organization_forms', function (array $row) {
            if ($row['group_code'] === null || $row['subgroup_code'] === null || $row['form_code'] === null) {
                return 'código do grupo, subgrupo ou forma de organização ausente';
            }

            $groupId = $this->id('groups', $row['group_code']);
            $subgroupId = $this->id('subgroups', $row['group_code'] . $row['subgroup_code']);
            if ($groupId === null || $subgroupId === null) {
                return 'grupo ou subgrupo não encontrado';
            }

            return [
                'competence_id' => $this->competenceId,
                'group_id'      => $groupId,
                'subgroup_id'   => $subgroupId,
                'code'          => $row['group_code'] . $row['subgroup_code'] . $row['form_code'],
                'name'          => $this->text('tb_forma_organizacao.txt', $row['name']),
            ];
        });
        $this->maps['organization_forms'] = $this->loadMap('organization_forms');

        $this->importSimpleCatalog('tb_financiamento.txt', 'financings');
        $this->maps['financings'] = $this->loadMap('financings');

        $this->importSimpleCatalog('tb_rubrica.txt', 'headings');
        $this->maps['headings'] = $this->loadMap('headings');

        $this->importProcedures();
        $this->maps['procedures'] = $this->loadMap('procedures');

        $this->importSimpleCatalog('tb_modalidade.txt', 'modalities');
        $this->maps['modalities'] = $this->loadMap('modalities');

        $this->importFile('tb_cid.txt', 'cids', function (array $row) {
            if ($row['code'] === null) {
                return 'código ausente';
            }

            return [
                'competence_id'     => $this->competenceId,
                'code'              => $row['code'],
                'name'              => $this->text('tb_cid.txt', $row['name']),
                'grievance'         => $this->text('tb_cid.txt', $row['grievance']),
                'gender'            => $this->text('tb_cid.txt', $row['gender']),
                'stadium'           => $this->text('tb_cid.txt', $row['stadium']),
                'irradiated_fields' => $this->toInt($row['irradiated_fields']),
            ];
        });
        $this->maps['cids'] = $this->loadMap('cids');

        $this->importSimpleCatalog('tb_tipo_leito.txt', 'bed_types');
        $this->maps['bed_types'] = $this->loadMap('bed_types');

        $this->importCatalogWithDescription('tb_regra_condicionada.txt', 'conditioned_rules');
        $this->maps['conditioned_rules'] = $this->loadMap('conditioned_rules');

        $this->importSimpleCatalog('tb_detalhe.txt', 'details');
        $this->maps['details'] = $this->loadMap('details');

        $this->importSimpleCatalog('tb_habilitacao.txt', 'licenses');
        $this->maps['licenses'] = $this->loadMap('licenses');

        $this->importCatalogWithDescription('tb_grupo_habilitacao.txt', 'license_groups');
        $this->maps['license_groups'] = $this->loadMap('license_groups');

        $this->importSimpleCatalog('tb_rede_atencao.txt', 'attention_networks');
        $this->maps['attention_networks'] = $this->loadMap('attention_networks');

        $this->importFile('tb_componente_rede.txt', 'network_components', function (array $row) {
            if ($row['code'] === null) {
                return 'código ausente';
            }

            $attentionNetworkId = $this->id('attention_networks', $row['attention_network_code']);
            if ($attentionNetworkId === null) {
                $this->note('tb_componente_rede.txt', 'rede de atenção não encontrada (gravado sem vínculo)');
            }

            return [
                'competence_id'        => $this->competenceId,
                'attention_network_id' => $attentionNetworkId,
                'code'                 => $row['code'],
                'name'                 => $this->text('tb_componente_rede.txt', $row['name']),
            ];
        });
        $this->maps['network_components'] = $this->loadMap('network_components');

        $this->importSimpleCatalog('tb_ocupacao.txt', 'ocupations');
        $this->maps['ocupations'] = $this->loadMap('ocupations');

        $this->importSimpleCatalog('tb_registro.txt', 'registers');
        $this->maps['registers'] = $this->loadMap('registers');

        $this->importSimpleCatalog('tb_renases.txt', 'renasess');
        $this->maps['renasess'] = $this->loadMap('renasess');

        $this->importSimpleCatalog('tb_servico.txt', 'services');
        $this->maps['services'] = $this->loadMap('services');

        $this->importFile('tb_servico_classificacao.txt', 'service_classifications', function (array $row) {
            if ($row['code'] === null || $row['service_code'] === null) {
                return 'código do serviço ou da classificação ausente';
            }

            $serviceId = $this->id('services', $row['service_code']);
            if ($serviceId === null) {
                return 'serviço não encontrado';
            }

            return [
                'competence_id' => $this->competenceId,
                'service_id'    => $serviceId,
                'code'          => $row['code'],
                'name'          => $this->text('tb_servico_classificacao.txt', $row['name']),
            ];
        });
        // O código da classificação só é único dentro do serviço.
        $this->maps['service_classifications'] = $this->loadMap('service_classifications', ['service_id', 'code']);

        $this->importFile('tb_sia_sih.txt', 'sia_sihs', function (array $row) {
            if ($row['code'] === null || $row['type'] === null) {
                return 'código ou tipo ausente';
            }

            return [
                'competence_id' => $this->competenceId,
                'code'          => $row['code'],
                'name'          => $this->text('tb_sia_sih.txt', $row['name']),
                'type'          => $row['type'],
            ];
        });
        $this->maps['sia_sihs'] = $this->loadMap('sia_sihs', ['code', 'type']);
        $this->maps['sia_sihs_by_code'] = $this->loadMap('sia_sihs');

        $this->importSimpleCatalog('tb_tuss.txt', 'tusses');
        $this->maps['tusses'] = $this->loadMap('tusses');
    }

    private function importProcedures(): void
    {
        $file = 'tb_procedimento.txt';

        $this->importFile($file, 'procedures', function (array $row) use ($file) {
            $code = $row['code'];
            if ($code === null) {
                return 'código do procedimento ausente';
            }

            // O código do procedimento carrega a hierarquia: GG SS FF NNNN.
            $groupId = $this->id('groups', substr($code, 0, 2));
            $subgroupId = $this->id('subgroups', substr($code, 0, 4));
            $organizationFormId = $this->id('organization_forms', substr($code, 0, 6));

            if ($organizationFormId === null) {
                $this->note($file, 'forma de organização não encontrada (gravado sem vínculo)');
            }

            $financingId = $this->id('financings', $row['financing_code']);
            if ($financingId === null) {
                $this->note($file, 'financiamento ausente ou não encontrado (gravado sem vínculo)');
            }

            $headingId = $this->id('headings', $row['heading_code']);
            if ($headingId === null && $row['heading_code'] !== null) {
                $this->note($file, 'rubrica não encontrada (gravado sem vínculo)');
            }

            return [
                'competence_id'                => $this->competenceId,
                'group_id'                     => $groupId,
                'subgroup_id'                  => $subgroupId,
                'organization_form_id'         => $organizationFormId,
                'financing_id'                 => $financingId,
                'heading_id'                   => $headingId,
                'code'                         => $code,
                'name'                         => $this->text($file, $row['name']),
                'complexity'                   => $this->text($file, $row['complexity']),
                'gender'                       => $this->text($file, $row['gender']),
                'max_execution'                => $this->toInt($row['max_execution']),
                'days_of_stay'                 => $this->toInt($row['days_of_stay']),
                'time_of_stay'                 => $this->toInt($row['time_of_stay']),
                'points'                       => $this->toInt($row['points']),
                'min_age'                      => $this->toInt($row['min_age']),
                'max_age'                      => $this->toInt($row['max_age']),
                'hospital_procedure_value'     => $this->toDecimal($file, $row['hospital_procedure_value']),
                'outpatient_procedure_value'   => $this->toDecimal($file, $row['outpatient_procedure_value']),
                'profissional_procedure_value' => $this->toDecimal($file, $row['profissional_procedure_value']),
            ];
        });
    }

    private function importDescriptions(): void
    {
        $this->importFile('tb_descricao.txt', 'procedure_descriptions', function (array $row) {
            $procedureId = $this->id('procedures', $row['procedure_code']);
            if ($procedureId === null) {
                return 'procedimento não encontrado';
            }

            return [
                'competence_id' => $this->competenceId,
                'procedure_id'  => $procedureId,
                'description'   => $row['description'],
            ];
        });

        $this->importFile('tb_descricao_detalhe.txt', 'detail_descriptions', function (array $row) {
            $detailId = $this->id('details', $row['detail_code']);
            if ($detailId === null) {
                return 'detalhe não encontrado';
            }

            return [
                'competence_id' => $this->competenceId,
                'detail_id'     => $detailId,
                'description'   => $row['description'],
            ];
        });
    }

    private function importRelations(): void
    {
        $this->importProcedureLink('rl_procedimento_modalidade.txt', 'procedure_modalities', 'modality_code', 'modalities', 'modality_id', 'modalidade');
        $this->importProcedureLink('rl_procedimento_leito.txt', 'procedure_bed_types', 'bed_type_code', 'bed_types', 'bed_type_id', 'tipo de leito');
        $this->importProcedureLink('rl_procedimento_regra_cond.txt', 'procedure_conditioned_rules', 'conditioned_rule_code', 'conditioned_rules', 'conditioned_rule_id', 'regra condicionada');
        $this->importProcedureLink('rl_procedimento_detalhe.txt', 'procedure_details', 'detail_code', 'details', 'detail_id', 'detalhe');
        $this->importProcedureLink('rl_procedimento_comp_rede.txt', 'procedure_network_components', 'network_component_code', 'network_components', 'network_component_id', 'componente de rede');
        $this->importProcedureLink('rl_procedimento_ocupacao.txt', 'procedure_ocupations', 'ocupation_code', 'ocupations', 'ocupation_id', 'ocupação');
        $this->importProcedureLink('rl_procedimento_registro.txt', 'procedure_registers', 'register_code', 'registers', 'register_id', 'registro');
        $this->importProcedureLink('rl_procedimento_renases.txt', 'procedure_renasess', 'renases_code', 'renasess', 'renases_id', 'RENASES');
        $this->importProcedureLink('rl_procedimento_tuss.txt', 'procedure_tusses', 'tuss_code', 'tusses', 'tuss_id', 'TUSS');
        $this->importProcedureLink('rl_procedimento_origem.txt', 'procedure_origins', 'origin_procedure_code', 'procedures', 'origin_procedure_id', 'procedimento de origem');

        $this->importFile('rl_procedimento_cid.txt', 'procedure_cids', function (array $row) {
            $procedureId = $this->id('procedures', $row['procedure_code']);
            if ($procedureId === null) {
                return 'procedimento não encontrado';
            }

            $cidId = $this->id('cids', $row['cid_code']);
            if ($cidId === null) {
                return 'CID não encontrado';
            }

            return [
                'procedure_id' => $procedureId,
                'cid_id'       => $cidId,
                'is_main'      => $this->toFlag($row['main']),
            ];
        });

        // O grupo de habilitação é opcional e o Postgres não barra duplicatas com NULL
        // no índice único, por isso esta tabela também é deduplicada em memória.
        $this->importFile('rl_procedimento_habilitacao.txt', 'procedure_licenses', function (array $row) {
            $procedureId = $this->id('procedures', $row['procedure_code']);
            if ($procedureId === null) {
                return 'procedimento não encontrado';
            }

            $licenseId = $this->id('licenses', $row['license_code']);
            if ($licenseId === null) {
                return 'habilitação não encontrada';
            }

            $licenseGroupId = $this->id('license_groups', $row['license_group_code']);
            if ($licenseGroupId === null && $row['license_group_code'] !== null) {
                $this->note('rl_procedimento_habilitacao.txt', 'grupo de habilitação não encontrado (gravado sem grupo)');
            }

            return [
                'procedure_id'     => $procedureId,
                'license_id'       => $licenseId,
                'license_group_id' => $licenseGroupId,
            ];
        }, ['procedure_id', 'license_id', 'license_group_id']);

        $this->importFile('rl_procedimento_servico.txt', 'procedure_services', function (array $row) {
            $procedureId = $this->id('procedures', $row['procedure_code']);
            if ($procedureId === null) {
                return 'procedimento não encontrado';
            }

            $serviceId = $this->id('services', $row['service_code']);
            if ($serviceId === null) {
                return 'serviço não encontrado';
            }

            $classificationId = $row['service_classification_code'] === null
                ? null
                : $this->id('service_classifications', $serviceId . '|' . $row['service_classification_code']);
            if ($classificationId === null) {
                return 'classificação do serviço não encontrada';
            }

            return [
                'procedure_id'              => $procedureId,
                'service_id'                => $serviceId,
                'service_classification_id' => $classificationId,
            ];
        });

        $this->importFile('rl_procedimento_sia_sih.txt', 'procedure_sia_sihs', function (array $row) {
            $procedureId = $this->id('procedures', $row['procedure_code']);
            if ($procedureId === null) {
                return 'procedimento não encontrado';
            }

            if ($row['sia_sih_code'] === null || $row['type'] === null) {
                return 'código SIA/SIH ou tipo ausente';
            }

            $siaSihId = $this->id('sia_sihs', $row['sia_sih_code'] . '|' . $row['type'])
                ?? $this->id('sia_sihs_by_code', $row['sia_sih_code']);
            if ($siaSihId === null) {
                return 'procedimento SIA/SIH não encontrado';
            }

            return [
                'procedure_id' => $procedureId,
                'sia_sih_id'   => $siaSihId,
                'type'         => $row['type'],
            ];
        });

        $this->importFile('rl_procedimento_compativel.txt', 'procedure_compatibles', function (array $row) {
            $ids = $this->resolveCompatibility($row);
            if (is_string($ids)) {
                return $ids;
            }

            return $ids + ['amount' => $this->toInt($row['amount'])];
        });

        $this->importFile('rl_procedimento_incremento.txt', 'procedure_increments', function (array $row) {
            $file = 'rl_procedimento_incremento.txt';

            $procedureId = $this->id('procedures', $row['procedure_code']);
            if ($procedureId === null) {
                return 'procedimento não encontrado';
            }

            $licenseId = $this->id('licenses', $row['license_code']);
            if ($licenseId === null) {
                return 'habilitação não encontrada';
            }

            return [
                'procedure_id'                            => $procedureId,
                'license_id'                              => $licenseId,
                'hospital_percentage_procedure_value'     => $this->toDecimal($file, $row['hospital_percentage_procedure_value']),
                'outpatient_percentage_procedure_value'   => $this->toDecimal($file, $row['outpatient_percentage_procedure_value']),
                'profissional_percentage_procedure_value' => $this->toDecimal($file, $row['profissional_percentage_procedure_value']),
            ];
        });

        $this->importFile('rl_excecao_compatibilidade.txt', 'procedure_exceptions', function (array $row) {
            $restrictionId = $this->id('procedures', $row['restriction_procedure_code']);
            if ($restrictionId === null) {
                return 'procedimento de restrição não encontrado';
            }

            $ids = $this->resolveCompatibility($row);
            if (is_string($ids)) {
                return $ids;
            }

            return ['restriction_procedure_id' => $restrictionId] + $ids;
        });
    }

    /**
     * Resolve as chaves comuns a compatibilidades e exceções.
     *
     * @return array|string os ids resolvidos, ou o motivo para descartar a linha.
     */
    private function resolveCompatibility(array $row): array|string
    {
        $procedureId = $this->id('procedures', $row['procedure_code']);
        if ($procedureId === null) {
            return 'procedimento principal não encontrado';
        }

        $compatibleProcedureId = $this->id('procedures', $row['compatible_procedure_code']);
        if ($compatibleProcedureId === null) {
            return 'procedimento compatível não encontrado';
        }

        $registerId = $this->id('registers', $row['register_code']);
        $compatibleRegisterId = $this->id('registers', $row['compatible_register_code']);
        if ($registerId === null || $compatibleRegisterId === null) {
            return 'registro não encontrado';
        }

        if ($row['type'] === null) {
            return 'tipo de compatibilidade ausente';
        }

        return [
            'procedure_id'            => $procedureId,
            'register_id'             => $registerId,
            'compatible_procedure_id' => $compatibleProcedureId,
            'compatible_register_id'  => $compatibleRegisterId,
            'type'                    => $row['type'],
        ];
    }

    /**
     * Torna a competência a única vigente (usado na importação e na troca manual).
     * Desmarca as outras antes de marcar a escolhida, por causa do índice único parcial
     * (competences_single_current_unique), que só admite uma vigente por vez.
     */
    private function makeCurrentCompetence(int $competenceId, string $now): void
    {
        $this->datasus()
            ->table('competences')
            ->where('id', '!=', $competenceId)
            ->where('is_current', true)
            ->update(['is_current' => false, 'updated_at' => $now]);

        $this->datasus()
            ->table('competences')
            ->where('id', $competenceId)
            ->update(['is_current' => true, 'updated_at' => $now]);
    }

    /*
    |--------------------------------------------------------------------------
    | Importadores genéricos
    |--------------------------------------------------------------------------
    */

    private function importSimpleCatalog(string $file, string $table): void
    {
        $this->importFile($file, $table, function (array $row) use ($file) {
            if ($row['code'] === null) {
                return 'código ausente';
            }

            return [
                'competence_id' => $this->competenceId,
                'code'          => $row['code'],
                'name'          => $this->text($file, $row['name']),
            ];
        });
    }

    private function importCatalogWithDescription(string $file, string $table): void
    {
        $this->importFile($file, $table, function (array $row) use ($file) {
            if ($row['code'] === null) {
                return 'código ausente';
            }

            return [
                'competence_id' => $this->competenceId,
                'code'          => $row['code'],
                'name'          => $this->text($file, $row['name']),
                'description'   => $row['description'],
            ];
        });
    }

    private function importProcedureLink(
        string $file,
        string $table,
        string $codeField,
        string $map,
        string $column,
        string $label
    ): void {
        $this->importFile($file, $table, function (array $row) use ($codeField, $map, $column, $label) {
            $procedureId = $this->id('procedures', $row['procedure_code']);
            if ($procedureId === null) {
                return 'procedimento não encontrado';
            }

            $relatedId = $this->id($map, $row[$codeField]);
            if ($relatedId === null) {
                return "{$label} não encontrado(a)";
            }

            return [
                'procedure_id' => $procedureId,
                $column        => $relatedId,
            ];
        });
    }

    /**
     * Lê o arquivo linha a linha e grava em lotes.
     * O $mapRow devolve o registro a gravar, ou uma string com o motivo para descartar a linha.
     * Linhas que violam um índice único são ignoradas pelo banco (ON CONFLICT DO NOTHING) e contadas.
     */
    private function importFile(string $file, string $table, callable $mapRow, ?array $dedupeBy = null): void
    {
        $buffer = [];
        $seen = [];

        foreach ($this->readRows($file) as $row) {
            $record = $mapRow($row);

            if (is_string($record)) {
                $this->skip($file, $record);
                continue;
            }

            if ($dedupeBy !== null) {
                $key = implode('|', array_map(fn ($column) => (string) ($record[$column] ?? ''), $dedupeBy));

                if (isset($seen[$key])) {
                    $this->skip($file, 'linha duplicada no arquivo');
                    continue;
                }

                $seen[$key] = true;
            }

            $record['created_at'] = $this->now;
            $record['updated_at'] = $this->now;
            $buffer[] = $record;

            if (count($buffer) >= self::CHUNK_SIZE) {
                $this->flush($file, $table, $buffer);
            }
        }

        $this->flush($file, $table, $buffer);
    }

    private function flush(string $file, string $table, array &$buffer): void
    {
        if ($buffer === []) {
            return;
        }

        $inserted = $this->datasus()->table($table)->insertOrIgnore($buffer);
        $duplicates = count($buffer) - $inserted;

        $this->report['files'][$file]['inserted'] += $inserted;

        if ($duplicates > 0) {
            $this->skip($file, 'linha duplicada (já existente para a competência)', $duplicates);
        }

        $buffer = [];
    }

    /**
     * @param array<int, string> $keyColumns
     * @return array<string, int>
     */
    private function loadMap(string $table, array $keyColumns = ['code']): array
    {
        $map = [];

        $rows = $this->datasus()
            ->table($table)
            ->where('competence_id', $this->competenceId)
            ->get(array_merge(['id'], $keyColumns));

        foreach ($rows as $row) {
            $key = implode('|', array_map(fn ($column) => (string) $row->{$column}, $keyColumns));
            $map[$key] = (int) $row->id;
        }

        return $map;
    }

    private function id(string $map, ?string $key): ?int
    {
        if ($key === null) {
            return null;
        }

        return $this->maps[$map][$key] ?? null;
    }

    /*
    |--------------------------------------------------------------------------
    | Leitura do zip
    |--------------------------------------------------------------------------
    */

    private function openZip(UploadedFile $file): void
    {
        $zip = new ZipArchive();
        $result = $zip->open($file->getRealPath(), ZipArchive::RDONLY);

        if ($result !== true) {
            throw new DomainException('Não foi possível abrir o arquivo .zip: ele está corrompido ou não é um zip válido.');
        }

        $this->zip = $zip;

        // Indexa pelo nome do arquivo, sem pasta e em minúsculas, para aceitar zips reempacotados.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);

            if ($name === false || str_ends_with($name, '/')) {
                continue;
            }

            $key = strtolower(basename($name));
            $this->entries[$key] ??= $name;
        }
    }

    private function ensureRequiredFiles(): void
    {
        $missing = array_values(array_filter(
            self::REQUIRED_FILES,
            fn (string $file) => !isset($this->entries[$file])
        ));

        if ($missing !== []) {
            throw new DomainException(
                'O arquivo não parece ser uma Tabela Unificada do SIGTAP completa. Arquivos obrigatórios ausentes: '
                . implode(', ', $missing) . '.'
            );
        }
    }

    /**
     * Usa a competência do nome do arquivo (ex.: TabelaUnificada_202612_v...) e confere
     * com a DT_COMPETENCIA de dentro do tb_procedimento.txt, quando o layout a informa.
     */
    private function resolveCompetenceName(string $originalName): string
    {
        $fromName = preg_match('/(?<!\d)(20\d{2}(?:0[1-9]|1[0-2]))(?!\d)/', pathinfo($originalName, PATHINFO_FILENAME), $matches)
            ? $matches[1]
            : null;

        $fromData = $this->readCompetenceFromData();

        if ($fromName !== null && $fromData !== null && $fromName !== $fromData) {
            throw new DomainException(
                "O nome do arquivo indica a competência {$fromName}, mas os dados são da competência {$fromData}."
            );
        }

        $competence = $fromData ?? $fromName;

        if ($competence === null) {
            throw new DomainException(
                'Não foi possível identificar a competência. Use o arquivo original do DATASUS (ex.: TabelaUnificada_202612_v2612101500.zip).'
            );
        }

        return $competence;
    }

    private function readCompetenceFromData(): ?string
    {
        $column = $this->readLayout('tb_procedimento.txt')['DT_COMPETENCIA'] ?? null;

        if ($column === null) {
            return null;
        }

        foreach ($this->readLines('tb_procedimento.txt') as $line) {
            $value = trim(mb_substr($line, $column[0], $column[1]));

            return preg_match('/^20\d{2}(0[1-9]|1[0-2])$/', $value) ? $value : null;
        }

        return null;
    }

    /**
     * Lê as linhas de dados já convertidas em campos (null quando vazio).
     */
    private function readRows(string $file): Generator
    {
        $this->report['files'][$file] = [
            'read'     => 0,
            'inserted' => 0,
            'skipped'  => 0,
            'layout'   => null,
            'notes'    => [],
        ];

        if (!isset($this->entries[$file])) {
            $this->report['missing_files'][] = $file;
            $this->report['files'][$file]['layout'] = 'arquivo ausente no zip';

            return;
        }

        $columns = $this->resolveColumns($file);

        foreach ($this->readLines($file) as $line) {
            $this->report['files'][$file]['read']++;

            $row = [];
            foreach ($columns as $field => [$start, $length]) {
                $value = trim(mb_substr($line, $start, $length));
                $row[$field] = $value === '' ? null : $value;
            }

            yield $row;
        }
    }

    /**
     * Linhas não vazias do arquivo, sempre em UTF-8.
     * O SIGTAP gera ISO-8859-1 (1 byte por caractere), então as posições do layout
     * continuam valendo depois da conversão quando contadas em caracteres (mb_substr).
     */
    private function readLines(string $file): Generator
    {
        $entry = $this->entries[$file] ?? null;

        if ($entry === null) {
            return;
        }

        $stream = $this->zip->getStream($entry);

        if ($stream === false) {
            $this->note($file, 'arquivo ilegível dentro do zip');
            Log::warning("SIGTAP: não foi possível ler {$file} dentro do zip.");

            return;
        }

        try {
            $first = true;

            while (($line = fgets($stream)) !== false) {
                if ($first) {
                    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
                    $first = false;
                }

                $line = rtrim($line, "\r\n");

                if (trim($line) === '') {
                    continue;
                }

                yield mb_check_encoding($line, 'UTF-8')
                    ? $line
                    : mb_convert_encoding($line, 'UTF-8', 'ISO-8859-1');
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * Posições de cada campo: do *_layout.txt quando houver, senão as fixas de LAYOUTS.
     *
     * @return array<string, array{0:int,1:int}>
     */
    private function resolveColumns(string $file): array
    {
        $layout = $this->readLayout($file);
        $columns = [];
        $fromLayout = 0;

        foreach (self::LAYOUTS[$file] as $field => [$column, $start, $length]) {
            if (isset($layout[$column])) {
                $columns[$field] = $layout[$column];
                $fromLayout++;
            } else {
                $columns[$field] = [$start, $length];

                if ($layout !== []) {
                    $this->note($file, "coluna {$column} ausente no layout (usada a posição padrão)");
                }
            }
        }

        $this->report['files'][$file]['layout'] = match (true) {
            $fromLayout === count($columns) => 'layout do arquivo',
            $fromLayout === 0               => 'posições padrão',
            default                         => 'misto',
        };

        return $columns;
    }

    /**
     * Lê o tb_xxx_layout.txt (Coluna, Tamanho, Inicio, Fim, Tipo) que acompanha cada tabela.
     * Se o layout não existir ou não tiver o cabeçalho esperado, devolve vazio e valem as posições fixas.
     *
     * @return array<string, array{0:int,1:int}>
     */
    private function readLayout(string $file): array
    {
        if (array_key_exists($file, $this->layouts)) {
            return $this->layouts[$file];
        }

        $layoutFile = preg_replace('/\.txt$/', '_layout.txt', $file);
        $normalize = fn (string $cell) => strtr(mb_strtoupper(trim($cell)), ['Í' => 'I']);

        $columns = [];
        $header = null;
        $delimiter = ',';

        foreach ($this->readLines($layoutFile) as $line) {
            if ($header === null) {
                $delimiter = substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
                $cells = array_map($normalize, str_getcsv($line, $delimiter, '"', '\\'));

                if (in_array('COLUNA', $cells, true) && in_array('TAMANHO', $cells, true) && in_array('INICIO', $cells, true)) {
                    $header = array_flip($cells);
                }

                continue;
            }

            $cells = array_map($normalize, str_getcsv($line, $delimiter, '"', '\\'));
            $name = $cells[$header['COLUNA']] ?? '';
            $size = $cells[$header['TAMANHO']] ?? '';
            $start = $cells[$header['INICIO']] ?? '';

            if ($name !== '' && ctype_digit($size) && ctype_digit($start) && (int) $start >= 1) {
                $columns[$name] = [(int) $start - 1, (int) $size];
            }
        }

        return $this->layouts[$file] = $columns;
    }

    /*
    |--------------------------------------------------------------------------
    | Conversões e relatório
    |--------------------------------------------------------------------------
    */

    private function text(string $file, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (mb_strlen($value) > self::MAX_STRING_LENGTH) {
            $this->note($file, 'texto maior que ' . self::MAX_STRING_LENGTH . ' caracteres (cortado)');

            return mb_substr($value, 0, self::MAX_STRING_LENGTH);
        }

        return $value;
    }

    private function toInt(?string $value): ?int
    {
        return $value !== null && preg_match('/^-?\d+$/', $value) ? (int) $value : null;
    }

    /**
     * O SIGTAP grava valores sem separador, com 2 casas implícitas (000000001234 = 12,34).
     * Valor ausente ou inválido vira 0,00, porque a coluna não aceita nulo.
     */
    private function toDecimal(string $file, ?string $value): string
    {
        if ($value === null) {
            return '0.00';
        }

        if (preg_match('/^\d+$/', $value)) {
            return number_format(((int) $value) / 100, 2, '.', '');
        }

        if (preg_match('/^\d+[.,]\d+$/', $value)) {
            return number_format((float) str_replace(',', '.', $value), 2, '.', '');
        }

        $this->note($file, 'valor numérico inválido (gravado como 0,00)');

        return '0.00';
    }

    private function toFlag(?string $value): bool
    {
        return in_array(strtoupper((string) $value), ['S', '1'], true);
    }

    private function skip(string $file, string $reason, int $count = 1): void
    {
        $this->report['files'][$file]['skipped'] += $count;
        $this->report['files'][$file]['notes'][$reason] = ($this->report['files'][$file]['notes'][$reason] ?? 0) + $count;
    }

    private function note(string $file, string $message): void
    {
        $this->report['files'][$file]['notes'][$message] = ($this->report['files'][$file]['notes'][$message] ?? 0) + 1;
    }

    private function totals(): array
    {
        $files = $this->report['files'];

        return [
            'read'     => array_sum(array_column($files, 'read')),
            'inserted' => array_sum(array_column($files, 'inserted')),
            'skipped'  => array_sum(array_column($files, 'skipped')),
        ];
    }

    private function resetState(): void
    {
        $this->zip = null;
        $this->entries = [];
        $this->layouts = [];
        $this->maps = [];
        $this->competenceId = null;
        $this->now = now()->toDateTimeString();
        $this->report = [
            'competence'    => null,
            'missing_files' => [],
            'files'         => [],
        ];
    }
}