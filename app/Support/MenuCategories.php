<?php

namespace App\Support;

/**
 * Catégories du menu principal, affichées sous forme d'onglets en haut des pages.
 *
 * Chaque catégorie a sa vue (resources/views/layouts/partials/categories/<clé>.blade.php)
 * qui contient les liens de la barre latérale, avec leurs propres contrôles d'accès.
 * Une catégorie dont la vue ne produit aucun lien pour l'utilisateur n'est pas affichée.
 */
class MenuCategories
{
    public const CATEGORIES = [
        'accueil' => [
            'label'  => 'Accueil',
            'icone'  => 'fa-home',
            'routes' => [
                'dashboard', 'patients.*', 'passages.*', 'tickets.*', 'agenda.*',
                'rendezvous.*', 'en_ligne.*', 'emploi-du-temps.*',
            ],
        ],
        'soins' => [
            'label'  => 'Soins',
            'icone'  => 'fa-stethoscope',
            'routes' => [
                'consultations.*', 'liste.*', 'urgences.*', 'hospitalisation.*', 'hospitalisations.*',
                'lits.*', 'maternity.*', 'accouchements.*', 'bloc.*', 'references.*',
                'transferts.*', 'infectiologie.*',
            ],
        ],
        'pharmacie' => [
            'label'  => 'Pharmacie et labo',
            'icone'  => 'fa-pills',
            'routes' => [
                'ordonnances.*', 'laboratoire.*', 'stock.*', 'achats.*', 'besoins.*', 'commandes.*',
                'familles.*', 'fournisseurs.*', 'inventaires.*', 'magasins.*', 'medicaments.*',
                'receptions.*', 'requisitions.*', 'unites.*', 'paiementscommande.*',
            ],
        ],
        'finances' => [
            'label'  => 'Finances',
            'icone'  => 'fa-coins',
            'routes' => [
                'caisse.*', 'budget.*', 'depenses.*', 'gratuites.*', 'bordereaux.*', 'conventions.*',
                'rapports.*', 'rapports-mensuels.*',
            ],
        ],
        'ressources' => [
            'label'  => 'Ressources',
            'icone'  => 'fa-users',
            'routes' => [
                'gardes.*', 'maintenance.*', 'syntheses.*', 'guide-clinique.*', 'referentiel.*',
            ],
        ],
        'administration' => [
            'label'  => 'Administration',
            'icone'  => 'fa-cogs',
            'routes' => [
                'plateforme.*', 'admin.*', 'services.*', 'users.*', 'roles.*', 'etablissement.*',
                'etablissements.*', 'guichets.*', 'asaco.*', 'modeles.*', 'audit.*', 'diagnostics.*', 'configuration*',
            ],
        ],
    ];

    /**
     * Catégories visibles par l'utilisateur connecté, avec le HTML de leurs liens,
     * et la catégorie de la page courante (null si la route n'est rattachée à aucune).
     *
     * @return array{categories: array<string, array{label: string, icone: string, html: string}>, active: ?string}
     */
    public static function construire(): array
    {
        $categories = [];

        foreach (self::CATEGORIES as $cle => $definition) {
            $html = trim(view('layouts.partials.categories.' . $cle)->render());

            if ($html === '') {
                continue;
            }

            $categories[$cle] = [
                'label' => $definition['label'],
                'icone' => $definition['icone'],
                'html'  => $html,
            ];
        }

        $active = self::categorieDeLaRoute();

        return [
            'categories' => $categories,
            'active'     => isset($categories[$active]) ? $active : null,
        ];
    }

    public static function categorieDeLaRoute(): ?string
    {
        $route = request()->route();

        if (! $route || ! $route->getName()) {
            return null;
        }

        foreach (self::CATEGORIES as $cle => $definition) {
            if (request()->routeIs(...$definition['routes'])) {
                return $cle;
            }
        }

        return null;
    }
}
