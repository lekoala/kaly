# Plan DX avant 1.0

Document de travail. Synthèse de la proposition « Rendre Kaly facile à prendre
en main avant la 1.0 » et de sa revue. Les lots sont indépendants sauf mention
contraire ; les critères de réussite sont des objectifs à mesurer, pas des
engagements chiffrés.

## Objectif

Réduire la charge cognitive et le nombre de décisions nécessaires pour
développer avec Kaly. L'objectif n'est pas seulement de mieux expliquer les
primitives existantes : il faut aussi éprouver leur composition dans une vraie
application et corriger les contrats qui créent une friction démontrée.

Deux règles guident les arbitrages :

> Une erreur de programmation ne doit pas être présentée comme une erreur
> d'utilisation de l'application.

> Aucune nouvelle abstraction sans friction démontrée, mais aucune API
> existante n'est intangible avant la 1.0.

Pour chaque friction, choisir la réponse la plus simple : suppression,
simplification, meilleur défaut, meilleure signature, diagnostic,
documentation puis, en dernier recours, nouvelle abstraction.

## Les trois niveaux de DX

| Niveau | Contenu | État |
|---|---|---|
| Première minute | installation, démarrage, première page, localisation des fichiers | déjà couvert par le scaffold actuel |
| Première heure | contrôleur, injection, validation, template, premier test HTTP | cœur des trois premières PR |
| Premier vrai développement | persistance, formulaire, redirection, permissions, transaction, tests isolés, évolution du code | dimension à ajouter au fil d'évaluation |

La première heure doit rester le premier jalon, mais le premier vrai
développement est celui qui révélera les frictions de composition susceptibles
de justifier une évolution d'API avant la 1.0.

## P0 · Trois petites PR pour la première heure

### 1. Faire aboutir le premier diagnostic de signature

Dans `ConventionResolver::collectParameters`, vérifier les types objets
incompatibles avant de consommer les segments de l'action sélectionnée, après
extraction du dernier `RequestInput`. Réutiliser `ActionSignature` et le
vocabulaire des routes explicites. Garder la résolution à la demande.

Message de référence pour le cas `wrong(HttpContext $ctx)` :

```text
Move HttpContext $ctx to the constructor of Blog\Controller\ArticleController because wrong() accepts only route scalars and a final RequestInput
```

Tester avec et sans segment, avec un scalaire avant le service et avec un
véritable input final. Conserver 404 pour l'entier absent ou invalide, 405
pour le mauvais verbe et des réponses de production sans détail interne.

Le passage de 404 à une erreur de développement peut empêcher un autre
resolver de prendre la suite. Si le contrat de repli exige la 404, enrichir
son motif en debug et conserver le repli. Documenter toute rupture retenue
selon [la politique du dépôt](AGENTS.md).

### 2. Relier la génération à la prochaine action

Après une création réussie, afficher une indication courte calculée depuis
les informations déjà disponibles, sans booter l'application :

| Commande | Indication proposée |
|---|---|
| `init` | `php -S 127.0.0.1:8000 -t public public/index.php`, puis le fichier à modifier pour `/` |
| `make:module Blog` | `GET /blog` par convention et le chemin du contrôleur généré |
| `make:script db:seed` | `php bin/db-seed.php --help` |

Tester le nom composé `content-hub`, le conflit, la relance sans changement et
`--dry-run`. Éviter les annonces de succès lors d'un échec. La commande ne
connaît pas les routes personnalisées.

Dans les contrôleurs générés, remplacer la liste abstraite des retours — ou
son absence — par un commentaire de trois lignes au maximum : lien URL →
méthode, règle constructeur / action et renvoi vers le guide. Garder
`index(): string`, aucun import inutilisé et aucun fichier supplémentaire.
Préserver les modifications locales lors d'une relance.

### 3. Faire évoluer le même exemple jusqu'au premier test

Créer une entrée « Ma première fonctionnalité » depuis le README, l'accueil
de la documentation et le scaffold. Le guide est écrit en anglais comme les
autres guides. Chaque étape montre le fichier complet à ce stade, la commande
et le résultat attendu :

1. partir de `/blog`, créer `ArticleController::show(int $id): array` et
   essayer une URL valide puis invalide ;
2. ajouter `index(ListingInput $input): array` avec le minimum sur `page`,
   puis rejouer les cas 200, 400 et 422 ;
3. injecter une dépendance au constructeur lorsqu'elle devient utile, par
   exemple `HttpContext` pour produire un lien avec `urlFor()` ;
4. écrire le premier test HTTP avec le moins de cérémonial possible ;
5. proposer une courte bifurcation HTML avec `kaly-tpl` et `View::of()`.

Le guide doit distinguer trois usages au lieu de présenter le test PHP manuel
comme le parcours applicatif recommandé :

| Usage | Solution |
|---|---|
| Prouver que Kaly fonctionne sans dépendance de test | [consumer-proof](consumer-proof/prove.php) en PHP pur |
| Tester une application Kaly au quotidien | intégration documentée avec `kaly-tests` |
| Utiliser un runner existant dans un projet | PHPUnit ou autre |

Le développeur ne devrait pas avoir à comprendre le cycle de vie complet de
l'application avant d'écrire son premier test. Le premier test recommandé doit
réutiliser les enseignements de l'expérience `kaly-tests` plutôt qu'exposer
systématiquement `boot()`, `shutdown()` et un code de sortie manuel.

La preuve du guide réutilise les mêmes sources que les exemples complets et le
test du scaffold. Ne pas créer un second projet de démonstration permanent.

## Fil d'évaluation · le premier vrai développement

Ne pas créer une nouvelle application témoin. Poursuivre l'expérience dans les
applications existantes, en particulier `kaly-blog`, `kaly-demo-app` et
`kaly-admin`, qui éprouvent aussi la composition de l'écosystème.

| Fonctionnalité | Ce qu'elle éprouve |
|---|---|
| Liste et détail d'articles | routing, query parameters, templates |
| Création d'un article | forms, validation, persistance, redirection |
| Publication d'un brouillon | autorisation, service métier, transaction |
| Ajout de tags | relations, `kaly-db`, opérations idempotentes |
| Export des articles | CLI, `Args`, `Paths`, `Fs` |
| Tests de ces fonctionnalités | cycle de vie, fixtures, isolation |

Pour chaque friction, relever très brièvement : intention, code écrit, détour
effectué, erreur possible. C'est ce relevé qui décide si la réponse appartient
au framework, à un package de l'écosystème, au scaffold ou à la documentation.

## P1 · Faciliter le travail quotidien

### 4. Rendre les choix visibles dans l'éditeur

Ajouter une table « Comment faire pour… » en tête du guide applicatif, avec des
renvois vers des exemples précis. Réutiliser les mêmes repères dans les PHPDoc
des points d'entrée et dans les références du [skill applicatif](skills/kaly/SKILL.md).

Commencer par les survols IDE de `App::default()`, `Module`, `HttpContext` et
`TestClient::for()`. Indiquer la phase valide, la dépendance optionnelle ou
l'effet de bord pertinent. Dans `HttpContext`, distinguer les lectures
applicatives des opérations pilotées par le cycle. Corriger le conseil
« put the rest inside it » de [http-context.md](docs/http-context.md), qui peut
encourager un stockage arbitraire.

La revue PHPDoc doit aussi servir à examiner l'API elle-même. L'ordre de
préférence pour rendre une opération compréhensible est :

1. le nom ;
2. la signature ;
3. la complétion IDE ;
4. la PHPDoc ;
5. le guide.

Si une opération simple nécessite systématiquement de lire un guide, vérifier
d'abord si l'API pourrait être meilleure. Relever en particulier :

- les méthodes dont le nom ne révèle pas suffisamment le contrat ;
- les membres publics visibles dans la complétion mais non destinés au
  développeur applicatif ;
- les décisions inutiles imposées par certaines signatures ;
- les chemins de code inutilement différents entre deux opérations similaires ;
- les séquences de méthodes qui doivent toujours être appelées ensemble ou
  dans un ordre précis.

Une séquence obligatoire est souvent le signe d'une abstraction inachevée.
Traiter les changements de visibilité de [la revue d'API](API-REVIEW.md)
séparément.

### 5. Organiser le dépannage autour du symptôme

Faire commencer [Debugging](docs/debugging.md) par les problèmes locaux avant
l'installation d'outils externes. Pour chaque symptôme, donner la première
vérification, un exemple minimal qui échoue, puis la correction :

- 404 / 405 — module propriétaire, contrôleur, verbe et arguments ;
- 400 / 422 — conversion et validation du même input ;
- vue absente — moteur non installé, namespace et chemin du template ;
- script ou test qui ne démarre pas — autoload, construction, boot et
  restauration du gestionnaire d'erreurs.

Pour « quelle action traite cette URL ? », n'expérimenter un script local que
si le guide ne suffit pas. Il doit interroger le routeur réel sans dispatcher
l'action. Abandonner si cela exige un second algorithme de routage ; une liste
exhaustive de routes serait trompeuse avec les conventions et les resolvers
libres.

## P2 · Choisir les helpers sur des usages observés

| Candidat | Expérience | Décision proposée |
|---|---|---|
| Redirection vers une action conventionnelle | comparer `RedirectException` avec `$ctx->urlFor()` et le helper nommé d'`AbstractController` | essayer localement `redirectToAction()` seulement si la combinaison revient |
| Écriture dans un sous-dossier de données | vérifier si les exports appellent inutilement `ensureDir()` avant `putFile()` | garder les primitives existantes et documenter que `Fs::putFile()` crée déjà le dossier parent |
| Cycle de test | compter les répétitions du boot et du nettoyage dans plusieurs suites | commencer par une fixture de l'application avant toute API partagée |
| Création d'un contrôleur | observer les erreurs de namespace et d'URL après le nouveau guide | n'ajouter `make:controller` que si les erreurs persistent et si la commande les évite réellement |

Un candidat mérite une API publique si plusieurs usages indépendants ont la
même sémantique, si le gain est explicable en une phrase et si l'échec reste
clair. Pour chaque ajout retenu, livrer tests, exemple, documentation et mise
à jour des références concernées. Aucun nouveau contrat obligatoire pour les
implémentations applicatives.

## Critères d'arrêt

Faire rejouer à une personne qui découvre Kaly et à une personne qui connaît
déjà le projet trois tâches sur la version de départ puis sur les PR
proposées. Changer les noms et les données au second passage pour limiter
l'effet de mémorisation.

| Tâche | Critère de réussite proposé |
|---|---|
| Créer une liste paginée testée | comprendre et reproduire 200, 400, 422 sans ouvrir `src/` |
| Réparer une signature invalide | identifier le constructeur dès le premier diagnostic, sans modifier l'URL |
| Ajouter un script d'export | retrouver son aide, choisir le dossier persistant et expliquer un échec d'écriture |

Relever le temps, les recherches dans `vendor/`, les mauvaises pistes et les
copier-coller. Si la tâche devient évidente avec les trois premières PR,
fermer les propositions d'outillage correspondantes. Le premier jalon peut se
terminer avec zéro nouveau symbole public, sans faire de cette discipline une
contrainte absolue.

## Séquence recommandée

1. ouvrir les trois PR P0 dans l'ordre ci-dessus, en intégrant dès la PR de
   test la distinction `consumer-proof` / `kaly-tests` / PHPUnit ;
2. poursuivre en parallèle le fil d'évaluation applicative dans les projets
   existants ;
3. arbitrer les frictions observées selon la hiérarchie suppression →
   simplification → défaut → signature → diagnostic → documentation →
   abstraction ;
4. seulement ensuite décider les helpers ou générateurs P2.
