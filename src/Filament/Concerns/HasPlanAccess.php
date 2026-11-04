<?php

namespace Unico\Core\Filament\Concerns;

use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Unico\Core\Access\AccessChecker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Piano della company e permessi EmployeeType sulle risorse Filament.
 * Le app lo riusano tramite App\Filament\Traits\HasPlanAccess.
 */
trait HasPlanAccess
{
    /**
     * Controlla la visibilità del menu di navigazione (per Resource e Page).
     */
    public static function shouldRegisterNavigation(): bool
    {
        if (static::navigationIsHidden()) {
            return false;
        }

        if (in_array(static::$navigationGroup, ['Settings', 'Configurazioni'], true) && ! \checkPiano('settings')) {
            return false;
        }

        return \checkPiano(static::getFeatureKey(), static::class) || static::isLockedByPlan();
    }

    /**
     * Con il piano che non copre la funzione la voce resta in menu, barrata e senza collegamento.
     *
     * @return array<int, NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        if (! static::isLockedByPlan()) {
            return $items;
        }

        return array_map(
            fn (NavigationItem $item): NavigationItem => $item
                // Filament scarta le voci senza indirizzo: "#" la tiene in menu e il click viene annullato.
                ->url('#')
                ->badge(null)
                ->extraAttributes([
                    'style' => 'opacity:.5;cursor:not-allowed;text-decoration:line-through;',
                    'title' => 'Non disponibile con il piano attuale',
                    'aria-disabled' => 'true',
                    'onclick' => 'event.preventDefault(); event.stopPropagation();',
                ]),
            $items,
        );
    }

    /**
     * Filament registra la voce solo se `canAccess()` è vero: con il piano che non copre la funzione la registriamo comunque, disabilitata.
     */
    public static function registerNavigationItems(): void
    {
        if (! static::isLockedByPlan() || ! static::shouldRegisterNavigation() || filled(static::getCluster())) {
            parent::registerNavigationItems();

            return;
        }

        if (method_exists(static::class, 'getParentResourceRegistration') && static::getParentResourceRegistration()) {
            return;
        }

        Filament::getCurrentOrDefaultPanel()->navigationItems(static::getNavigationItems());
    }

    /** La funzione è preclusa dal solo piano della company (non dal ruolo). */
    protected static function isLockedByPlan(): bool
    {
        return app(AccessChecker::class)->lockedByPlan(static::getFeatureKey());
    }

    public static function canAccess(): bool
    {
        return static::hasPlanFeatureAccess();
    }

    /**
     * Controlla la visibilità delle schede/relazioni (per RelationManager).
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return \checkPiano(static::getFeatureKey(), static::class);
    }

    /**
     * Gate unico piano + ruolo, riusato da tutti i metodi di autorizzazione.
     *
     * Il controllo vale anche sull'accesso CRUD, non solo sulla voce di menu:
     * un ruolo senza la feature non apre la risorsa nemmeno con l'URL diretto.
     */
    protected static function hasPlanFeatureAccess(bool $write = false, ?string $action = null): bool
    {
        return \checkPiano(static::getFeatureKey(), static::class, $write, $action);
    }

    public static function canViewAny(): bool
    {
        return static::hasPlanFeatureAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::hasPlanFeatureAccess();
    }

    public static function canCreate(): bool
    {
        return static::hasPlanFeatureAccess(write: true, action: 'create');
    }

    public static function canEdit(Model $record): bool
    {
        return static::hasPlanFeatureAccess(write: true, action: 'update');
    }

    public static function canDelete(Model $record): bool
    {
        return static::hasPlanFeatureAccess(write: true, action: 'delete');
    }

    public static function canDeleteAny(): bool
    {
        return static::hasPlanFeatureAccess(write: true, action: 'delete');
    }

    public static function canForceDelete(Model $record): bool
    {
        return static::hasPlanFeatureAccess(write: true, action: 'delete');
    }

    public static function canRestore(Model $record): bool
    {
        return static::hasPlanFeatureAccess(write: true, action: 'update');
    }

    /**
     * Chiave della feature: proprietà esplicita, relazione, slug Filament, oppure il nome della classe.
     */
    protected static function getFeatureKey(): string
    {
        if (property_exists(static::class, 'featureKey') && static::$featureKey !== null) {
            return static::$featureKey;
        }

        if (method_exists(static::class, 'getRelationshipName')) {
            return static::getRelationshipName();
        }

        if (property_exists(static::class, 'relationship') && static::$relationship !== null) {
            return static::$relationship;
        }

        if (method_exists(static::class, 'getSlug')) {
            return static::getSlug();
        }

        return Str::kebab(class_basename(static::class));
    }

    /**
     * `$shouldRegisterNavigation = false` sulla risorsa resta vincolante:
     * il controllo del piano non rimette in menu una voce nascosta di proposito.
     */
    protected static function navigationIsHidden(): bool
    {
        $property = new \ReflectionClass(static::class)->getProperty('shouldRegisterNavigation');

        if ($property->getDeclaringClass()->getName() === \Filament\Resources\Resource::class) {
            return false;
        }

        return $property->getValue() === false;
    }
}
