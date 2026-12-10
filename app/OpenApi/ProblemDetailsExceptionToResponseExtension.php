<?php

namespace App\OpenApi;

use Dedoc\Scramble\Extensions\ExceptionToResponseExtension;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types as OpenApi;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * BIL-205 : documente les erreurs 404 et 422 au format du contrat
 * (Problem Details, voir App\Exceptions\ApiProblemRenderer) au lieu
 * du format par défaut de Laravel que Scramble suppose.
 */
class ProblemDetailsExceptionToResponseExtension extends ExceptionToResponseExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && ($this->isValidation($type) || $this->isNotFound($type));
    }

    public function toResponse(Type $type): ?Response
    {
        if (! $type instanceof ObjectType) {
            return null;
        }

        if ($this->isValidation($type)) {
            $body = $this->problem(
                slug: 'validation-failed',
                title: 'Données invalides',
                status: 422,
                detail: 'Les données envoyées ne sont pas valides.',
            )
                ->addProperty('errors', (new OpenApi\ObjectType)
                    ->setDescription('Messages d\'erreur par champ fautif (ex. : « filter.category », « sort »).')
                    ->additionalProperties((new OpenApi\ArrayType)->setItems(new OpenApi\StringType))
                    ->example(['sort' => ['Le champ sort sélectionné est invalide.']]))
                ->setRequired(['type', 'title', 'status', 'detail', 'errors']);

            return Response::make(422)
                ->setDescription('Paramètres invalides (format Problem Details)')
                ->setContent('application/problem+json', Schema::fromType($body));
        }

        $body = $this->problem(
            slug: 'not-found',
            title: 'Ressource introuvable',
            status: 404,
            detail: 'Aucun événement publié ne correspond à cet identifiant.',
        );

        return Response::make(404)
            ->setDescription('Ressource introuvable (format Problem Details)')
            ->setContent('application/problem+json', Schema::fromType($body));
    }

    public function reference(ObjectType $type): Reference
    {
        $name = $this->isValidation($type) ? 'ProblemValidationError' : 'ProblemNotFound';

        return new Reference('responses', $name, $this->components);
    }

    private function problem(string $slug, string $title, int $status, string $detail): OpenApi\ObjectType
    {
        return (new OpenApi\ObjectType)
            ->addProperty('type', (new OpenApi\StringType)->format('uri')
                ->setDescription('URI identifiant le type d\'erreur.')
                ->example("https://api.tickethub.test/errors/{$slug}"))
            ->addProperty('title', (new OpenApi\StringType)
                ->setDescription('Résumé lisible du type d\'erreur.')
                ->example($title))
            ->addProperty('status', (new OpenApi\IntegerType)
                ->setDescription('Code HTTP.')
                ->example($status))
            ->addProperty('detail', (new OpenApi\StringType)
                ->setDescription('Explication propre à cette occurrence.')
                ->example($detail))
            ->setRequired(['type', 'title', 'status', 'detail']);
    }

    private function isValidation(ObjectType $type): bool
    {
        return $type->isInstanceOf(ValidationException::class);
    }

    private function isNotFound(ObjectType $type): bool
    {
        return $type->isInstanceOf(NotFoundHttpException::class)
            || $type->isInstanceOf(RecordsNotFoundException::class);
    }
}
