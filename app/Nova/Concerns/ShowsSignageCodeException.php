<?php

declare(strict_types=1);

namespace App\Nova\Concerns;

use App\Support\SignageCodeExceptions;
use Laravel\Nova\Fields\Heading;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Il messaggio delle tracce con i cartelli sbagliati (oc:9160), in testa alla detail view della
 * traccia e a quella del suo codice.
 */
trait ShowsSignageCodeException
{
    /**
     * Solo sulla detail view: sull'index sarebbe una query per ogni riga.
     *
     * @return list<Heading>
     */
    protected function signageCodeExceptionFields(NovaRequest $request, ?int $trackId): array
    {
        $message = $request->isResourceDetailRequest() ? SignageCodeExceptions::messageFor($trackId) : null;

        return $message === null ? [] : [
            Heading::make('<p class="font-bold text-yellow-600">'.e($message).'</p>')->asHtml()->onlyOnDetail(),
        ];
    }
}
