<?php

namespace App\Http\Controllers;

use App\Models\Competence;
use App\Services\SigtapService;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class SigtapController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        protected SigtapService $sigtapService
    ) {}

    /**
     * Listar as competências importadas (mais recente primeiro).
     * GET /datasus/sigtap/get-competences
     */
    public function getCompetences(): JsonResponse
    {
        $this->authorize('datasus/sigtap listar');

        $competences = $this->sigtapService->getCompetences();

        return response()->json($competences, JsonResponse::HTTP_OK);
    }

    /**
     * Importar o zip da Tabela Unificada do SIGTAP como uma nova competência.
     * POST /datasus/sigtap/process (multipart, campo "file")
     */
    public function process(Request $request): JsonResponse
    {
        $this->authorize('datasus/sigtap importar');

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:zip', 'max:204800'],
        ]);

        try {
            $report = $this->sigtapService->importCompetence($validated['file'], $request);
        } catch (DomainException $e) {
            return response()->json(
                ['message' => $e->getMessage()],
                JsonResponse::HTTP_UNPROCESSABLE_ENTITY
            );
        } catch (Throwable $e) {
            return response()->json(
                ['message' => 'Erro inesperado ao importar a competência. Nada foi gravado; os detalhes estão no log.'],
                JsonResponse::HTTP_INTERNAL_SERVER_ERROR
            );
        }

        return response()->json([
            'message' => "Competência {$report['competence']} importada com sucesso.",
            'report'  => $report,
        ], JsonResponse::HTTP_CREATED);
    }

    /**
     * Tornar uma competência a vigente (todas as outras passam a is_current = false).
     * PATCH /datasus/sigtap/competences/{id}/current
     */
    public function currentCompetence(Request $request, Competence $competence): JsonResponse
    {
        $this->authorize('datasus/sigtap atualizar');

        try {
            $competence = $this->sigtapService->setCurrentCompetence($competence, $request);
        } catch (ModelNotFoundException) {
            return response()->json(
                ['message' => 'Competência não encontrada.'],
                JsonResponse::HTTP_NOT_FOUND
            );
        } catch (DomainException $e) {
            return response()->json(
                ['message' => $e->getMessage()],
                JsonResponse::HTTP_UNPROCESSABLE_ENTITY
            );
        } catch (Throwable $e) {
            return response()->json(
                ['message' => 'Erro inesperado ao definir a competência vigente. Nada foi alterado; os detalhes estão no log.'],
                JsonResponse::HTTP_INTERNAL_SERVER_ERROR
            );
        }

        return response()->json([
            'message'    => "Competência definida como vigente.",
        ], JsonResponse::HTTP_OK);
    }
}
