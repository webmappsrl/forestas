<?php

declare(strict_types=1);

namespace App\Nova\Concerns;

use Kongulov\NovaTabTranslatable\NovaTabTranslatable;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\FieldCollection;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * L'index mostra solo le colonne elencate dalla Resource, nell'ordine in cui le elenca (oc:9223).
 *
 * Di suo Nova porta sull'index ogni campo di `fields()` che non sia escluso, anche quelli dentro i
 * tab e quelli che il package aggiunge. Con un elenco, un campo nuovo non compare finché non lo si
 * aggiunge qui.
 *
 * Si sceglie fra le colonne già preparate da Nova, e non con `fieldsForIndex()`: per contare i campi
 * dell'anteprima Nova lo chiama insieme a `fields()`, e i campi si costruirebbero tre volte per riga
 * invece di due (su 10 sentieri 1240 query invece di 850). Fra i suoi campi, inoltre, Nova cerca le
 * relazioni con cui mostra quelli del pivot.
 */
trait HasIndexColumns
{
    /**
     * Le colonne dell'index, in ordine: l'attribute del campo oppure la classe del Field, che prende
     * tutti i campi di quella classe. Un campo traducibile si indica con l'attribute che contiene.
     *
     * @return list<string>
     */
    abstract protected function indexColumns(): array;

    /**
     * @return FieldCollection<int, Field>
     */
    public function indexFields(NovaRequest $request): FieldCollection
    {
        $fields = parent::indexFields($request);

        $columns = [];
        foreach ($this->indexColumns() as $column) {
            foreach ($fields as $field) {
                if ($this->isIndexColumn($field, $column)) {
                    $columns[] = $field;
                }
            }
        }

        // In una relazione restano anche i campi del pivot, come «Ruolo» negli «Enti» di un sentiero.
        foreach ($fields as $field) {
            if ($field->pivot) {
                $columns[] = $field;
            }
        }

        return FieldCollection::make($columns);
    }

    private function isIndexColumn(Field $field, string $column): bool
    {
        if ($field->pivot) {
            return false;
        }

        if ($field instanceof NovaTabTranslatable) {
            return in_array($column, array_column($field->originalFields, 'attribute'), true);
        }

        return $field->attribute === $column || $field instanceof $column;
    }
}
