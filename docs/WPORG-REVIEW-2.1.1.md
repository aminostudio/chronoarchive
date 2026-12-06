# ChronoArchive 2.1.1 — Revue WordPress.org et recette

La revue du 6 décembre 2026 concerne le ZIP 2.1.0 issu de la PR #34, commit `a1e0e36da4a97a8aee8640bfeace7aa7e9642695`. La candidate 2.1.1 conserve le slug et le domaine de traduction `chronoarchive`, les licences et les crédits d’Annual Archive. Les preuves de certification se rattachent au commit de tête de la PR 2.1.1 et au SHA256 du ZIP installable.

## Observations et corrections

| Observation WordPress.org | Correction dans la candidate | Vérification |
| --- | --- | --- |
| Saisie de code arbitraire dans le réglage CSS et sortie inline | Retrait du champ, du traitement, de l’approbation et du handle de la feuille inline. L’option active ne contient que les réglages courants. Les anciennes lignes restent en lecture seule pour récupérer le texte et revenir en arrière. L’interface dirige vers le CSS additionnel de WordPress. | Sauvegarde via Settings API, multisite, transitions bêta et stable, absence d’effet CSS dans Chromium. |
| Préfixage des déclarations et des identifiants globaux | Préfixage des classes, de la fonction d’enregistrement du widget, du global, du groupe Settings API, de l’option active, des clés de cache, des query vars, des hooks propres au widget et des handles de ressources. Les tags partagés sont retirés et le filtre d’attributs suit le tag ChronoArchive. | Inventaire ci-dessous, tests de collisions, contrôles WordPress, multisite et Plugin Check. |
| Compte absent des contributeurs | `Contributors: aminostudiofr` dans `readme.txt`. Les attributions et la licence d’origine restent dans le code distribué et la notice. | Métadonnées stables et catégorie Plugin Repo. |
| URL du script de widget construite à partir du répertoire des plugins standard | Tous les scripts et styles du plugin utilisent `plugins_url()` avec `CHRONOARCHIVE_PLUGIN_FILE`, défini dans le fichier principal. Le lien dans l’administration utilise ce même fichier avec `plugin_basename()`. Les fichiers sont chargés avec la version de la candidate. | Vérification des quatre URL et fichiers via les chargeurs WordPress standard et must-use. |

## Inventaire du préfixage

- Déclarations hors classe et globales. `ChronoArchive_Plugin`, `ChronoArchive_Widget`, `chronoarchive_register_widget()`, `$chronoarchive_plugin` et `CHRONOARCHIVE_PLUGIN_FILE`. Les méthodes et la constante `VERSION` ont la portée de leur classe. Les signatures `WP_Widget::widget()`, `update()` et `form()` suivent WordPress.
- Stockage et cache. `chronoarchive_options`, groupe `chronoarchive_settings`, widget `chronoarchive_widget` et cache `chronoarchive_archives` avec clés `chronoarchive_grouped:`. Le widget conserve son identifiant de base historique et WordPress conserve ses lignes `widget_chronoarchive_widget` et `sidebars_widgets`. Aucun transient, table, endpoint REST/AJAX, type de publication ou métadonnée spécifique au plugin.
- Navigation. Query vars `chronoarchive_week`, `chronoarchive_decade` et marqueur interne `chronoarchive_origin`. `[chronoarchive]` correspond au slug distinct du plugin. Son enregistrement respecte tout callback existant sur ce tag. WordPress expose le filtre d’attributs `shortcode_atts_chronoarchive`. L’extension ne revendique plus `[archives]` ni `[arcpromat]` et ne déclenche plus `shortcode_atts_archives`.
- Ressources. `chronoarchive_admin`, `chronoarchive_widget_admin` et `chronoarchive_dropdown`. Les sélecteurs, données et propriétés CSS propres à l’interface portent la marque ChronoArchive. Les scripts restent dans une portée locale. Le script hérité conserve sa notice de licence.
- Hooks WordPress. Les noms natifs restent tels quels, notamment `widget_title`, `get_archives_link`, `getarchives_where`, `getarchives_join`, `the_title`, `pre_get_posts`, `query_vars` et `get_the_archive_title`. Ils ne constituent pas une déclaration de hook du plugin. Les titres passent par `get_the_title()`. Si `getarchives_where` ou `getarchives_join` contient encore des callbacks, ChronoArchive bloque le rendu sans les déclencher. Migrer ces restrictions vers les hooks de requêtes WordPress décrits dans le readme.

### Compatibilités à signaler au relecteur

`[chronoarchive]` utilise le slug entier comme identifiant stable. Le conserver évite de modifier les blocs déjà écrits. Si le relecteur exige un séparateur dans ce nom, consigner son accord explicite avant de conserver le tag comme exception. Les deux tags génériques retirés n’ont aucun alias de secours et ne demandent aucune exception. Les deux anciennes clés d’options restent lues pour retrouver les réglages pris en charge. Elles ne sont ni déclarées dans Settings API ni réécrites par la candidate. Les valeurs CSS ne sont ni traitées ni affichées par le plugin.

## Migration à effectuer sur une copie de recette

1. Sauvegarder la base et les fichiers et vérifier la restauration. Identifier par site les blocs Shortcode, contenus et widgets qui contiennent `[archives]` ou `[arcpromat]`. Vérifier à quelle extension appartient chaque occurrence. Remplacer uniquement les occurrences ChronoArchive par `[chronoarchive]`, avec les mêmes attributs et, le cas échéant, la balise fermante correspondante. Conserver les occurrences gérées par un autre plugin. Vérifier les liens publics enregistrés qui contiennent `chrono_week` ou `decade`, et y substituer respectivement `chronoarchive_week` ou `chronoarchive_decade` lorsque ChronoArchive en est propriétaire.
2. Examiner les callbacks personnalisés des thèmes, extensions et mu-plugins. Modifier seulement ceux destinés à ChronoArchive. Les callbacks qui doivent viser le filtre d’attributs ChronoArchive passent de `shortcode_atts_archives` à `shortcode_atts_chronoarchive`.

   | Ancien hook | Hook ChronoArchive 2.1.1 |
   | --- | --- |
   | `widget_format`, `widget_type`, `widget_before`, `widget_after`, `widget_limit` | `chronoarchive_widget_format`, `chronoarchive_widget_type`, `chronoarchive_widget_before`, `chronoarchive_widget_after`, `chronoarchive_widget_limit` |
   | `widget_order`, `widget_alpha_order`, `widget_post_order` | `chronoarchive_widget_order`, `chronoarchive_widget_alpha_order`, `chronoarchive_widget_post_order` |
   | `widget_slelect_text`, `widget_post_type` | `chronoarchive_widget_select_text`, `chronoarchive_widget_post_type` |
   | `widget_archive_args`, `widget_archive_dropdown_args` | `chronoarchive_widget_archive_args`, `chronoarchive_widget_archive_dropdown_args` |
   | `widget_title` | `widget_title`, hook WordPress natif |

   Une présence sur `getarchives_where` ou `getarchives_join`, même sans modification du fragment, bloque maintenant le rendu jusqu’à migration. Les intégrations PHP qui appelaient directement `WP_Plugin_ChronoArchive::wp_get_archives_advanced()` doivent utiliser `ChronoArchive_Plugin::wp_get_archives_advanced()`.
3. Si du CSS historique doit être repris, identifier le site et relire ses options sur le clone ou la sauvegarde. Avec WP-CLI dans le contexte du site, `wp option get WP_ChronoArchive_options --format=json` et `wp option get ChronoArchiveoptions --format=json` affichent les lignes présentes. Copier les règles voulues après revue, puis tester le CSS additionnel de l’éditeur de site ou du personnalisateur WordPress. Garder les exports privés. Les anciennes lignes et l’approbation CSS éventuelle servent à la récupération historique.
4. Installer le ZIP exact et vérifier le rendu des sept modes, les permaliens simples et réécrits, le widget existant, les réglages, les URL de ressources et la cohabitation avec les propriétaires d’anciens shortcodes. Vérifier que la CSS historique n’a aucun effet avant une migration manuelle. Sur multisite, répéter sur le site principal et au moins un sous-site.
5. Restaurer la version précédente et son périmètre d’activation sur le clone. Les anciennes versions lisent encore leurs anciens réglages, y compris le CSS. Restaurer aussi l’état du CSS natif et des contenus si la recette les a modifiés. Le [guide de sauvegarde et de rollback](HANDOFF-RELEASE-2.1.0.md#rollback) détaille les vérifications et la restauration complète. Pour partir d’une bêta au dossier `ChronoArchive/`, utiliser la procédure de changement de casse du même guide en adaptant la version attendue à `2.1.1`. Pour partir de 2.1.0, les deux ZIP utilisent `chronoarchive/`.

## Resoumission par le mainteneur

- Vérifier le commit, le SHA256, le manifeste et les rapports Plugin Check et Plugin Repo de la candidate. Comparer les résultats de la matrice, du navigateur et des transitions au SHA de la PR. Joindre la capture actualisée de l’écran des réglages au dossier de recette si nécessaire.
- Valider la sauvegarde restaurable et la recette LAB. Conserver la liste des contenus ou intégrations migrés et la décision sur les identifiants historiques.
- Une fois autorisé, utiliser le compte `aminostudiofr` pour remplacer le ZIP dans la soumission WordPress.org existante. Répondre ensuite dans le fil du 6 décembre. Le fil de revue précise que le relecteur réexaminera le plugin entier. Indiquer surtout la conservation des données historiques et des contenus tiers, ainsi que l’identifiant `[chronoarchive]` si une clarification est nécessaire.
