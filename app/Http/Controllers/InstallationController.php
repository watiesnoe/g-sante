<?php

namespace App\Http\Controllers;

use App\Models\Etablissement;
use App\Models\Role;
use App\Models\User;
use App\Services\EtablissementService;
use App\Support\Installation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Assistant de premier lancement de la version installable : crée l'établissement
 * et le compte de son administrateur, puis indique l'adresse à saisir sur les
 * autres postes du réseau.
 *
 * Ouvert seulement tant qu'aucun compte n'existe, et seulement depuis le serveur
 * lui-même (sauf GSANTE_INSTALLATION_DISTANTE=true, pour un serveur sans écran) :
 * un autre poste du réseau ne peut pas s'approprier l'installation.
 */
class InstallationController extends Controller
{
    public function formulaire(Request $request)
    {
        $this->verifierAccesAssistant($request);

        return view('installation.formulaire', ['types' => Etablissement::TYPES]);
    }

    public function enregistrer(Request $request, EtablissementService $service)
    {
        $this->verifierAccesAssistant($request);

        $donnees = $request->validate([
            'etablissement.type'      => ['required', Rule::in(array_keys(Etablissement::TYPES))],
            'etablissement.nom'       => 'required|string|max:255',
            'etablissement.region'    => 'nullable|string|max:255',
            'etablissement.district'  => 'nullable|string|max:255',
            'etablissement.adresse'   => 'nullable|string|max:255',
            'etablissement.telephone' => 'nullable|string|max:255',
            'admin.prenom'    => 'required|string|max:100',
            'admin.nom'       => 'required|string|max:100',
            'admin.email'     => 'required|email|max:255',
            'admin.telephone' => 'nullable|string|max:30',
            // Même exigence que gsante:admin (10 caractères, lettres et chiffres), messages en français
            'admin.password'  => ['required', 'confirmed', 'min:10', function (string $attribut, mixed $valeur, \Closure $echec) {
                if (!preg_match('/\pL/u', (string) $valeur)) {
                    $echec('Le mot de passe doit contenir au moins une lettre.');
                }
                if (!preg_match('/\d/', (string) $valeur)) {
                    $echec('Le mot de passe doit contenir au moins un chiffre.');
                }
            }],
        ], [
            // Pas de fichier lang/fr/validation.php : messages donnés ici
            'required'                 => 'Le champ « :attribute » est obligatoire.',
            'max'                      => 'Le champ « :attribute » est trop long (:max caractères au plus).',
            'email'                    => 'L\'adresse e-mail n\'est pas valide.',
            'in'                       => 'Choisissez un type d\'établissement dans la liste.',
            'confirmed'                => 'Les deux mots de passe ne correspondent pas.',
            'admin.password.min'       => 'Le mot de passe doit faire au moins :min caractères.',
        ], [
            'etablissement.type' => 'type',
            'etablissement.nom'  => 'nom de l\'établissement',
            'admin.prenom'       => 'prénom',
            'admin.nom'          => 'nom',
            'admin.email'        => 'e-mail',
            'admin.password'     => 'mot de passe',
        ]);

        $role = Role::where('name', 'admin')->where('guard_name', 'web')->first();
        if (!$role) {
            return back()->withInput()->withErrors(['installation' => 'Les rôles ne sont pas encore créés : relancez la préparation de l\'installation (« php artisan gsante:preparer »).']);
        }

        DB::transaction(function () use ($donnees, $role, $service) {
            $admin = $donnees['admin'];
            $user = new User([
                'name'      => trim($admin['prenom'] . ' ' . $admin['nom']),
                'prenom'    => $admin['prenom'],
                'nom'       => $admin['nom'],
                'email'     => mb_strtolower($admin['email']),
                'telephone' => $admin['telephone'] ?? null,
                'password'  => $admin['password'],
                'statut'    => 'actif',
            ]);
            $user->forceFill(['uuid' => (string) Str::uuid()])->save();
            $user->assignRole($role);

            // L'établissement est rattaché au compte connecté (EtablissementService::creer)
            Auth::login($user);
            $service->creer($donnees['etablissement']);
        });

        Installation::marquerTerminee();
        $request->session()->regenerate();

        return redirect()->route('installation.terminee');
    }

    public function terminee(Request $request)
    {
        $port = $request->getPort();
        $suffixe = in_array($port, [80, 443], true) ? '' : ':' . $port;

        return view('installation.terminee', [
            'adresses' => array_map(fn(string $ip) => $request->getScheme() . '://' . $ip . $suffixe, Installation::adressesReseauLocal()),
            'accueil'  => \App\Http\Controllers\Auth\AuthenticatedSessionController::accueil($request->user()),
        ]);
    }

    private function verifierAccesAssistant(Request $request): void
    {
        abort_if(Installation::terminee(), 404);
        abort_unless(
            in_array($request->ip(), ['127.0.0.1', '::1'], true) || config('gsante.installation_distante'),
            403,
            'Terminez l\'installation sur l\'ordinateur serveur lui-même (adresse http://localhost).'
        );
    }
}
