<?php

namespace App\Http\Controllers;

use App\Models\ServiceMedical;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests; // 👈 ajoute ceci
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules;

class UserController extends Controller
{
    use AuthorizesRequests;
    /**
     * Afficher la liste des utilisateurs
     */
    public function index(Request $request)
    {
        // Vérifier les permissions
        $this->authorize('viewAny', User::class);

        // Si la requête est AJAX (pour DataTables)
        if ($request->ajax()) {
            // Seulement le personnel de l'établissement courant (SEC-04), sans les comptes de démonstration
            $users = User::select(['id', 'uuid', 'name', 'prenom', 'nom', 'email', 'telephone', 'photo', 'statut', 'created_at'])
                ->deLEtablissement()
                ->whereDoesntHave('roles', fn($q) => $q->where('name', 'super_admin'))
                ->where('compte_demo', false)
                ->with('roles:id,name,libelle')
                ->latest()
                ->get();

            return datatables()->of($users)
                ->addIndexColumn()
                ->addColumn('photo', function ($user) {
                    $photo = $user->photo ? asset('storage/' . $user->photo) : 'https://ui-avatars.com/api/?name='.urlencode($user->prenom.' '.$user->nom).'&background=random';
                    return '<img src="' . $photo . '" class="rounded-circle" width="40" height="40" style="object-fit:cover;">';
                })
                ->addColumn('utilisateur', function ($user) {
                    return '<strong>' . e($user->prenom . ' ' . $user->nom) . '</strong><br><small>' . e($user->email) . '</small>';
                })
                ->addColumn('contact', fn($user) => $user->telephone ?? '-')
                ->addColumn('role', function ($user) {
                    $role = $user->roles->first();
                    return $role ? ucfirst($role->libelle ?? $role->name) : '-';
                })
                ->addColumn('statut', function ($user) {
                    $badge = $user->statut === 'actif' ? 'success' : 'danger';
                    return "<span class='badge bg-{$badge} text-uppercase'>{$user->statut}</span>";
                })
                ->addColumn('date_creation', fn($user) => $user->created_at ? $user->created_at->format('d-m-Y') : '-')
                ->addColumn('actions', function ($user) {
                    $statusIcon  = $user->statut === 'actif' ? 'fa-toggle-on' : 'fa-toggle-off';
                    $statusClass = $user->statut === 'actif' ? 'btn-outline-success' : 'btn-outline-warning';
                    
                    $edit   = '<a href="'.route('users.edit', $user->uuid).'" class="btn btn-sm btn-outline-info" title="Modifier"><i class="fa fa-pencil-alt"></i></a>';
                    $status = '<button type="button" class="btn btn-sm '.$statusClass.' toggle-status" data-id="'.$user->uuid.'" title="Changer statut"><i class="fa '.$statusIcon.'"></i></button>';
                    $delete = '<button type="button" class="btn btn-sm btn-outline-danger delete-user" data-id="'.$user->uuid.'" title="Supprimer"><i class="fa fa-trash"></i></button>';
                    
                    if ($this->refusDesactivation($user)) {
                        $status = $delete = ''; // son propre compte ou celui du propriétaire
                    }

                    return '<div class="d-flex align-items-center justify-content-center gap-1">' . $edit . $status . $delete . '</div>';
                })

                ->rawColumns(['photo', 'utilisateur', 'statut', 'actions'])
                ->make(true);
        }

        $stats = [
            'total'    => \App\Models\Etablissement::tableUtilisateurs()->where('compte_demo', false)->count(),
            'actifs'   => \App\Models\Etablissement::tableUtilisateurs()->where('compte_demo', false)->where('statut', 'actif')->count(),
            'inactifs' => \App\Models\Etablissement::tableUtilisateurs()->where('compte_demo', false)->where('statut', 'inactif')->count(),
        ];

        $roles = \Spatie\Permission\Models\Role::all();
        $permissions = \Spatie\Permission\Models\Permission::all()->groupBy(function($perm) {
            return explode('.', $perm->name)[0];
        });

        return view('auth.index', compact('stats', 'roles', 'permissions'));
    }

    public function getData(Request $request)
    {
        // 🔒 Annuaire du personnel (e-mails, téléphones) : mêmes droits que la liste des utilisateurs
        $this->authorize('viewAny', User::class);

        // Comptes affectés à l'établissement courant (EF-01.03)
        $users = User::deLEtablissement()->whereDoesntHave('roles', fn($q) => $q->where('name', 'super_admin'))->latest()->get();

        return datatables()->of($users)
            ->addColumn('photo', function($user){
                $photo = $user->photo ? asset('storage/' . $user->photo) : 'https://ui-avatars.com/api/?name='.urlencode($user->prenom.' '.$user->nom).'&background=random';
                return '<img src="' . $photo . '" width="40" height="40" class="rounded-circle" style="object-fit:cover;">';
            })
            ->addColumn('contact', function($user){
                return e($user->email) . '<br>' . e($user->telephone);
            })
            ->addColumn('actions', function ($user) {
                $statusIcon  = $user->statut === 'actif' ? 'fa-toggle-on' : 'fa-toggle-off';
                $statusClass = $user->statut === 'actif' ? 'btn-outline-success' : 'btn-outline-warning';
                
                $edit   = '<a href="'.route('users.edit', $user->uuid).'" class="btn btn-sm btn-outline-info" title="Modifier"><i class="fa fa-pencil-alt"></i></a>';
                $status = '<button type="button" class="btn btn-sm '.$statusClass.' toggleStatus" data-id="'.$user->uuid.'" title="Changer statut"><i class="fa '.$statusIcon.'"></i></button>';
                $delete = '<button type="button" class="btn btn-sm btn-outline-danger deleteUser" data-id="'.$user->uuid.'" title="Supprimer"><i class="fa fa-trash"></i></button>';
                
                return '<div class="d-flex align-items-center justify-content-center gap-1">' . $edit . $status . $delete . '</div>';
            })->rawColumns(['photo','contact','actions'])
            ->make(true);
    }

    public function create()
    {
        $this->authorize('create', User::class);

        $services = ServiceMedical::orderBy('nom')->get();
        $roles = $this->rolesAttribuables();
        $etablissements = Auth::user()->etablissementsAccessibles();
        $etablissementsUtilisateur = [\App\Models\Etablissement::courantId()];

        return view('users.create', compact('services', 'roles', 'etablissements', 'etablissementsUtilisateur'));
    }

    /**
     * Enregistrer un nouvel utilisateur
     */
    public function store(Request $request)
    {
        $this->authorize('create', User::class);

        // Validation des données
        $validated = $request->validate([
            'prenom' => 'required|string|max:255',
            'nom' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'telephone' => 'nullable|string|max:20',
            'adresse' => 'nullable|string|max:500',
            'role' => 'required|exists:roles,name',
            'service_medical_id' => 'nullable|required_if:role,medecin|existe:service_medicals,id',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'etablissements' => 'nullable|array',
            'etablissements.*' => 'integer|exists:etablissements,id',
        ]);

        // 🔒 Seul le super-admin crée un super-admin ou un propriétaire
        if (!$this->rolesAttribuables()->contains('name', $validated['role'])) {
            return back()->withInput()->withErrors(['role' => 'Vous ne pouvez pas attribuer ce rôle.']);
        }

        // Limite d'utilisateurs de la formule d'abonnement
        if ($limite = app(\App\Services\AbonnementService::class)->depassement(\App\Models\Etablissement::courant(), 'utilisateurs')) {
            return back()->withInput()->withErrors(['email' => $limite]);
        }

        // Gestion de la photo
        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo')->store('users', 'public');
        }

        // Création de l'utilisateur
        $user = User::create([
            'name' => $validated['prenom'] . ' ' . $validated['nom'],
            'prenom' => $validated['prenom'],
            'nom' => $validated['nom'],
            'email' => $validated['email'],
            'telephone' => $validated['telephone'] ?? null,
            'adresse' => $validated['adresse'] ?? null,
            'service_medical_id' => $validated['service_medical_id'] ?? null,
            'password' => Hash::make($validated['password']),
            'photo' => $validated['photo'] ?? null,
            'statut' => 'actif', // valeur par défaut
        ]);
        // 🔒 Mot de passe choisi par l'administrateur : provisoire, à changer à la première connexion
        // (sinon l'administrateur connaît le mot de passe et la signature des consultations ne prouve rien)
        $user->forceFill(['doit_changer_mot_de_passe' => true])->save();

        $user->assignRole($validated['role']);
        $user->etablissements()->sync($this->etablissementsAutorises($request));

        if ($request->has('permissions')) {
            $user->syncPermissions($this->permissionsAccordables((array) $request->permissions));
        }

        return redirect()->route('users.index')
            ->with('success', 'Utilisateur créé avec succès');
    }

    /**
     * Afficher les détails d'un utilisateur
     */
    public function show(User $user)
    {
        $this->authorize('view', $user);
        $this->exigerMemeEtablissement($user);

        return view('users.show', compact('user'));
    }

    public function edit(User $user)
    {
        $this->authorize('update', $user);
        $this->exigerMemeEtablissement($user);

        $services = ServiceMedical::orderBy('nom')->get();
        $roles = $this->rolesAttribuables($user->roles->first()?->name);

        $statuts = [
            'actif' => 'Actif',
            'inactif' => 'Inactif',
            'suspendu' => 'Suspendu'
        ];
        
        $permissions = \Spatie\Permission\Models\Permission::all()->groupBy(function($perm) {
            return explode('.', $perm->name)[0];
        });
        
        $userRole = $user->roles->first()?->name;
        $userPermissions = $user->getDirectPermissions()->pluck('name')->toArray();
        $etablissements = Auth::user()->etablissementsAccessibles();
        $etablissementsUtilisateur = $user->etablissements()->pluck('etablissements.id')->all();

        $statutVerrouille = $this->refusDesactivation($user);

        return view('users.edit', compact('user', 'services', 'roles', 'statuts', 'permissions', 'userRole', 'userPermissions', 'etablissements', 'etablissementsUtilisateur', 'statutVerrouille'));
    }

    public function update(Request $request, User $user)
    {
        $this->authorize('update', $user);
        $this->exigerMemeEtablissement($user);

        $validated = $request->validate([
            'prenom' => 'required|string|max:255',
            'nom' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'telephone' => 'nullable|string|max:50',
            'adresse' => 'nullable|string|max:255',
            'role' => 'required|exists:roles,name',
            'statut' => 'required|in:actif,inactif,suspendu',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'permissions' => 'nullable|array',
            'service_medical_id' => 'nullable|required_if:role,medecin|existe:service_medicals,id',
        ]);

        // 🔒 Seul un super_admin peut promouvoir un compte au rôle super_admin
        // 🔒 Seul le super-admin attribue le rôle super-admin ou propriétaire (le rôle actuel peut être conservé)
        if (!$this->rolesAttribuables($user->roles->first()?->name)->contains('name', $validated['role'])) {
            return back()->withInput()->withErrors(['role' => 'Vous ne pouvez pas attribuer ce rôle.']);
        }

        // 🔒 Rôle, statut, droits et affectations ne changent que par un administrateur,
        // jamais sur son propre compte : un médecin qui modifie son profil ne peut pas
        // se nommer administrateur, ni un administrateur s'accorder un droit de plateforme
        $gereLesDroits = Auth::user()->estSuperAdmin()
            || (Auth::user()->can('users.edit') && $user->id !== Auth::id());
        if (!$gereLesDroits) {
            $validated['role'] = $user->roles->first()?->name ?? $validated['role'];
            $validated['statut'] = $user->statut;
        }
        if ($validated['statut'] !== 'actif' && $validated['statut'] !== $user->statut && ($refus = $this->refusDesactivation($user))) {
            return back()->withInput()->withErrors(['statut' => $refus]);
        }
        // 🔒 Changer l'e-mail d'un autre compte permet de le récupérer par « mot de passe oublié »
        if (mb_strtolower($validated['email']) !== mb_strtolower($user->email) && ($refus = $this->refusChangementEmail($user))) {
            return back()->withInput()->withErrors(['email' => $refus]);
        }

        // 🔒 Mise à jour explicite (jamais $request->except(), qui laisserait passer
        // n'importe quel champ fillable du modèle, comme "password", sans validation)
        $user->forceFill(['compte_demo' => false]); // compte géré par l'établissement : toujours visible
        $user->update([
            'prenom' => $validated['prenom'],
            'nom' => $validated['nom'],
            'name' => $validated['prenom'] . ' ' . $validated['nom'],
            'email' => $validated['email'],
            'telephone' => $validated['telephone'] ?? null,
            'adresse' => $validated['adresse'] ?? null,
            'service_medical_id' => $validated['service_medical_id'] ?? null,
            'statut' => $validated['statut'],
        ]);

        if ($gereLesDroits) {
            $user->syncRoles([$validated['role']]);

            // Affectations : on ne touche qu'aux établissements que l'administrateur gère lui-même
            $geres = Auth::user()->etablissementsAccessibles()->pluck('id');
            $horsPerimetre = $user->etablissements()->whereNotIn('etablissements.id', $geres)->pluck('etablissements.id');
            $user->etablissements()->sync($horsPerimetre->merge($this->etablissementsAutorises($request))->unique()->all());

            // Droits accordés directement : seulement ceux que l'administrateur peut accorder ;
            // ceux qu'il ne gère pas (droits de plateforme) sont conservés tels quels
            $nonGeres = $user->getDirectPermissions()->pluck('name')->diff($this->permissionsAccordables($user->getDirectPermissions()->pluck('name')->all()));
            $user->syncPermissions(collect($this->permissionsAccordables((array) $request->input('permissions', [])))->merge($nonGeres)->unique()->values()->all());
        }

        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('users', 'public');
            $user->photo = $path;
            $user->save();
        }

        return redirect()->route('users.index')
            ->with('success', "Utilisateur {$user->prenom} {$user->nom} mis à jour avec succès !");
    }


    /**
     * Changer le statut d'un utilisateur
     */
    public function updateStatus(Request $request, User $user)
    {
        // 🔒 Vérifiée avant le try/catch pour ne pas être avalée en erreur 500 générique
        $this->authorize('update', $user);
        $this->exigerMemeEtablissement($user);

        // Hors du try/catch : un statut hors liste reçoit un message de validation (422), pas une erreur 500
        $request->validate([
            'statut' => 'required|in:actif,inactif,suspendu'
        ], ['statut.in' => 'Statut inconnu : choisissez actif, inactif ou suspendu.']);

        try {
            if ($request->statut !== 'actif' && ($refus = $this->refusDesactivation($user))) {
                return response()->json(['success' => false, 'message' => $refus], 403);
            }

            // ✅ Mise à jour dans la base
            // Réactiver un compte : dans la limite d'utilisateurs de la formule
            if ($request->statut === 'actif' && $user->statut !== 'actif'
                && ($limite = app(\App\Services\AbonnementService::class)->depassement(\App\Models\Etablissement::courant(), 'utilisateurs'))) {
                return response()->json(['success' => false, 'message' => $limite], 422);
            }

            $user->update(['statut' => $request->statut]);
            // Compte géré par l'établissement : il reste dans la liste pour pouvoir être réactivé
            $user->forceFill(['compte_demo' => false])->save();

            // ✅ Journalisation (utile pour déboguer)
            Log::info('✅ Statut utilisateur mis à jour', [
                'user_id' => $user->id,
                'nouveau_statut' => $request->statut,
            ]);

            // ✅ Réponse JSON vers ton AJAX
            return response()->json([
                'success' => true,
                'message' => "Compte de {$user->prenom} {$user->nom} : statut « {$user->statut} » enregistré.",
                'statut' => $user->statut
            ]);
        } catch (\Exception $e) {
            Log::error('❌ Erreur updateStatus : '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => "Erreur lors de la mise à jour du statut.",
            ], 500);
        }
    }

    /**
     * Supprimer un utilisateur
     */
    public function destroy(User $user)
    {
        $this->authorize('delete', $user);
        $this->exigerMemeEtablissement($user);

        // Ni son propre compte, ni celui d'un propriétaire (sauf super-admin)
        if ($refus = $this->refusDesactivation($user)) {
            if (request()->ajax()) {
                return response()->json(['message' => $refus], 403);
            }
            return redirect()->back()->with('error', $refus);
        }

        // 🔒 Un compte qui a une activité (consultations, tickets, caisse…) ne se supprime pas :
        // la base le refuse (clés étrangères RESTRICT) et il doit être désactivé à la place.
        try {
            DB::transaction(fn() => $user->delete());
        } catch (\Illuminate\Database\QueryException $e) {
            $refus = 'Ce compte a une activité enregistrée (consultations, tickets, caisse…) : désactivez-le au lieu de le supprimer.';
            if (request()->ajax() || request()->expectsJson()) {
                return response()->json(['message' => $refus], 422);
            }
            return redirect()->back()->with('error', $refus);
        }

        // Supprimer la photo une fois le compte effectivement supprimé
        if ($user->photo) {
            Storage::disk('public')->delete($user->photo);
        }

        if (request()->ajax()) {
            return response()->json(['message' => 'Utilisateur supprimé avec succès.']);
        }
        
        return redirect()->route('users.index')
            ->with('success', 'Utilisateur supprimé avec succès.');
    }

    /**
     * Afficher le profil de l'utilisateur connecté
     */
    public function profile()
    {
        $user = Auth::user();
        return view('application.profile', compact('user'));
    }

    /**
     * Mettre à jour le profil de l'utilisateur connecté
     */
    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'prenom' => 'required|string|max:255',
            'nom' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'telephone' => 'nullable|string|max:20',
            'adresse' => 'nullable|string|max:500',
            'password' => 'nullable|confirmed|min:8',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $user->update([
            'name' => $validated['prenom'] . ' ' . $validated['nom'],
            'prenom' => $validated['prenom'],
            'nom' => $validated['nom'],
            'email' => $validated['email'],
            'telephone' => $validated['telephone'],
            'adresse' => $validated['adresse'],
        ]);

        if ($request->filled('password')) {
            $user->update([
                'password' => Hash::make($validated['password']),
            ]);
        }

        if ($request->hasFile('photo')) {
            if ($user->photo) {
                Storage::disk('public')->delete($user->photo);
            }
            $user->update([
                'photo' => $request->file('photo')->store('users', 'public'),
            ]);
        }

        return redirect()->route('profile.edit')
            ->with('success', 'Profil mis à jour avec succès.');
    }

    /**
     * Afficher la liste des médecins
     */
    public function medecins(Request $request)
    {
        $query = User::deLEtablissement()->role('medecin')->where('statut', 'actif');

        // Texte seulement : un tableau (?search[]=…) provoquait une erreur 500
        if (is_string($request->search) && $request->search !== '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('prenom', 'like', "%{$search}%")
                    ->orWhere('nom', 'like', "%{$search}%");
            });
        }

        $medecins = $query->latest()->paginate(20);

        return view('users.medecins', compact('medecins'));
    }



    /** Établissements cochés, limités à ceux de l'administrateur ; au moins l'établissement courant. */
    private function etablissementsAutorises(Request $request): array
    {
        $geres = Auth::user()->etablissementsAccessibles()->pluck('id');
        $choisis = collect($request->input('etablissements', []))->map(fn($id) => (int) $id)->intersect($geres);

        return ($choisis->isEmpty() ? collect([\App\Models\Etablissement::courantId()]) : $choisis)->values()->all();
    }

    /**
     * Droits qu'un compte peut accorder : tous pour le super-admin ; sinon ceux
     * qu'il possède lui-même, hors droits de plateforme (rôles, établissements).
     */
    private function permissionsAccordables(array $demandees): array
    {
        $demandees = collect($demandees)->filter(fn($p) => is_string($p) && $p !== '');
        if (Auth::user()->estSuperAdmin()) {
            return $demandees->values()->all();
        }

        return $demandees->intersect(Auth::user()->getAllPermissions()->pluck('name'))
            ->diff(User::PERMISSIONS_PLATEFORME)->values()->all();
    }

    /** Rôles réservés à la plateforme : seul le super-admin peut les attribuer. */
    // Les rôles des élus de l'ASACO suivent leur mandat : ils se donnent depuis l'écran ASACO
    private const ROLES_RESERVES = ['super_admin', 'admin', 'president_asaco', 'tresorier_asaco'];

    /**
     * Rôles que l'utilisateur connecté peut attribuer. Le propriétaire d'un
     * établissement est créé par le super-admin (Plateforme → Nouvel espace) :
     * ni lui ni son personnel ne peuvent créer un autre propriétaire ou un super-admin.
     * $roleActuel reste proposé pour ne pas casser la modification d'un compte existant.
     */
    private function rolesAttribuables(?string $roleActuel = null)
    {
        return \Spatie\Permission\Models\Role::query()
            ->when(!Auth::user()->estSuperAdmin(), fn($q) => $q->where(fn($w) => $w->whereNotIn('name', self::ROLES_RESERVES)
                ->when($roleActuel, fn($w) => $w->orWhere('name', $roleActuel))))
            ->orderBy('id')->get();
    }

    /**
     * Comptes qu'on ne peut ni désactiver ni supprimer : le sien, et celui d'un
     * propriétaire (rôle « admin »), sauf pour le super-admin de la plateforme.
     * Renvoie le motif du refus, ou null si l'action est permise.
     */
    private function refusDesactivation(User $user): ?string
    {
        if ($user->id === Auth::id()) {
            return 'Vous ne pouvez pas désactiver ni supprimer votre propre compte.';
        }
        if ($user->hasRole('admin') && !Auth::user()->estSuperAdmin()) {
            return 'Le compte du propriétaire de l\'établissement ne peut être désactivé ou supprimé que par l\'administrateur de la plateforme.';
        }

        return null;
    }

    /**
     * L'adresse e-mail d'un compte sert à le récupérer : seul le super-admin peut changer celle
     * d'un propriétaire (rôle « admin ») ou d'un compte rattaché à un établissement que
     * l'administrateur connecté ne gère pas. Son propre e-mail se change depuis le profil.
     */
    private function refusChangementEmail(User $user): ?string
    {
        if (Auth::user()->estSuperAdmin()) {
            return null;
        }
        if ($user->id === Auth::id()) {
            return 'Changez votre adresse e-mail depuis votre profil (le mot de passe actuel y est demandé).';
        }
        if ($user->hasRole('admin')) {
            return 'L\'adresse e-mail d\'un propriétaire ne peut être changée que par l\'administrateur de la plateforme.';
        }
        $geres = Auth::user()->etablissementsAccessibles()->pluck('id');
        if ($user->etablissements()->whereNotIn('etablissements.id', $geres)->exists()) {
            return 'Ce compte travaille aussi dans un établissement que vous ne gérez pas : seul l\'administrateur de la plateforme peut changer son adresse e-mail.';
        }

        return null;
    }

    /** Un administrateur ne gère que les comptes de son établissement (SEC-04). */
    private function exigerMemeEtablissement(User $user): void
    {
        if (Auth::user()->hasRole(['super_admin', 'superadmin'])) {
            return;
        }
        abort_unless($user->etablissements()->where('etablissements.id', \App\Models\Etablissement::courantId())->exists(), 404);
    }
}
