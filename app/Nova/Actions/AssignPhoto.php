<?php

declare(strict_types=1);

namespace App\Nova\Actions;

use App\Nova\Concerns\HasPhotoContentFields;
use App\Services\PhotoLibraryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use League\Flysystem\FilesystemException;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Wm\WmPackage\Models\Media;

/**
 * «Assegna a…» nella pagina «Media» dei contenuti (oc:9234): copia la foto su un altro contenuto. Le due foto sono poi
 * indipendenti, come con «Add Existing Media» nel form dei contenuti.
 */
class AssignPhoto extends Action
{
    use HasPhotoContentFields;

    public function __construct()
    {
        $this->sole()->showInline();
    }

    public function name(): string
    {
        return __('Assign to…');
    }

    public function uriKey(): string
    {
        return 'assign-photo';
    }

    /** @return array<int, mixed> */
    public function fields(NovaRequest $request): array
    {
        return $this->contentFields();
    }

    /** @param  Collection<int, Media>  $models */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $library = app(PhotoLibraryService::class);
        $photo = $models->first();
        $content = self::selectedContent($fields->get('content_type'), $fields->get('content_id'));
        if ($content === null) {
            return Action::danger(__('This content no longer exists.'));
        }
        if ($library->contentHasPhoto($content, $photo)) {
            return Action::danger(__('This content already has the same photo.'));
        }

        try {
            $library->assignPhoto(auth()->user(), $photo, $content);
        } catch (AuthorizationException) {
            return Action::danger(__('You cannot change the photos of this content.'));
        } catch (FileIsTooBig) {
            return Action::danger(__('This photo is too large to be copied.'));
        } catch (FileCannotBeAdded|FilesystemException) {
            return Action::danger(__('The file of this photo cannot be read: it was not assigned.'));
        }

        return Action::message(__('Photo assigned.'));
    }
}
