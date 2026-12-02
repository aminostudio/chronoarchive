# ChronoArchive 2.1.0 — Checklist et recette de distribution

Ce guide est destiné au référent QA et au mainteneur Amino Studio. Consigner les résultats techniques sur la PR brouillon de référence. L'autorisation de recette sur le LAB et l'autorisation de soumission relèvent du mainteneur.

## Checklist WordPress.org

- [ ] Relever le SHA complet de la candidate et vérifier que chaque contrôle obligatoire a effectivement réussi sur ce SHA. Consigner les liens des workflows, les résultats des jobs et les artefacts correspondants. Un contrôle ignoré reste à exécuter.
- [ ] Vérifier `Version`, la constante `VERSION`, `Stable tag`, le changelog et la notice de mise à niveau en `2.1.0`. Vérifier le slug et le domaine de traduction `chronoarchive`, les contributeurs, les versions WordPress et PHP annoncées et la cohérence du `readme.txt`. [Documentation du readme](https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/)
- [ ] Vérifier la licence GPL-2.0-or-later, l'attribution d'Annual Archive à Twinpictures et les notices de tiers dans le ZIP, notamment pour le script hérité du widget. [Règles du répertoire](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)
- [ ] Vérifier que deux builds issus du même commit produisent les mêmes octets. Vérifier le SHA-256, l'intégrité, le manifeste et la taille du ZIP. Il doit avoir une seule racine `chronoarchive/`, contenir le fichier principal et ses ressources, et exclure les tests, les scripts de build, les fichiers de CI et les configurations locales.
- [ ] Archiver les rapports officiels Plugin Check sur le ZIP exact pour toutes les catégories et pour `plugin_repo` séparément. Vérifier zéro erreur et zéro avertissement. [Plugin Check](https://wordpress.org/plugins/plugin-check/)
- [ ] Vérifier les résultats des contrôles PHP et JavaScript, de la matrice WordPress/PHP/MariaDB, du multisite, des régressions SQL/XSS, des tests HTTP et Chromium, du benchmark et de la mise à niveau avec rollback pour les trois bêtas isolées. Lire la décision documentée pour chaque avis de sécurité hérité. [Audit XSS hérité](FINAL-XSS-AUDIT-2026-11-16.md)
- [ ] Faire valider la recette LAB protégée, la preuve de restauration et les limites de compatibilité décrites ci-dessous. Relever le résultat, le responsable, le SHA du commit et celui de l'archive.
- [ ] Faire confirmer par le mainteneur le compte WordPress.org, le slug demandé, l'autorisation explicite de soumettre et le ZIP à transmettre. Conserver le ZIP contrôlé à l'identique pour cette étape. [Formulaire de soumission](https://wordpress.org/plugins/developers/add/)

## Recette LAB protégée

### Préparer la fenêtre de recette

1. Confirmer l'hôte `labo.aminostudio.fr`, le répertoire WordPress, la base, le préfixe et les droits d'administration auprès du référent LAB. Vérifier depuis une session anonyme que la protection Under Construction est active. Conserver cette protection pendant toute la fenêtre.
2. Relever l'état réel du LAB avant intervention. La dernière observation consignée donne `2.1.0-beta3` actif dans `ChronoArchive/chronoarchive.php`, la page QA nº 70 publiée, la page nº 75 en brouillon et l'option `WP_ChronoArchive_options` absente. Confirmer ces observations sur place, relever les widgets, le thème, la structure des permaliens, le premier jour de la semaine et l'état d'activation par site ou réseau. [Observation historique](LAB-ACCEPTANCE-2026-11-16.md)
3. Créer une sauvegarde cohérente hors de la racine publique. Inclure la base complète, les fichiers WordPress, `wp-content`, le répertoire `ChronoArchive/` exact, la configuration, les règles de réécriture et les fichiers éventuels hors du répertoire WordPress. Consigner le point de sauvegarde et vérifier une restauration sur un clone isolé, avec les mêmes versions de PHP et de base de données. Le ZIP de rollback issu du dépôt sert aux tests automatisés. Pour le LAB, utiliser la sauvegarde de son installation.
4. Consigner l'état exact des options `WP_ChronoArchive_options`, `widget_chronoarchive_widget`, `sidebars_widgets` et `active_plugins`, y compris l'absence éventuelle d'une ligne. En multisite, consigner ces valeurs pour chaque site concerné et relever `active_sitewide_plugins` pour chaque réseau concerné. Stocker les exports et captures avec la sauvegarde, avec des droits d'accès restreints.
5. Vérifier le SHA-256 de l'archive avec la valeur du dossier de livraison, tester le ZIP et examiner son manifeste. En présence du répertoire `ChronoArchive/` déjà installé, planifier une bascule explicite du nom de dossier. Sur un système sensible à la casse, l'installation du ZIP officiel crée le répertoire distinct `chronoarchive/`.

### Basculer vers le ZIP exact

L'exemple suppose un LAB monosite, le ZIP stable approuvé pour cette recette et une sauvegarde du LAB dont la restauration a été vérifiée. Exécuter avec le compte système de WordPress, dans une session dédiée. Renseigner les chemins absolus, le nom de la base confirmé et la somme de contrôle du dossier de livraison. Prévoir un répertoire privé hors racine publique sur le même système de fichiers que les plugins pour déplacer le dossier historique.

```bash
set -euo pipefail

lab_root='/chemin/absolu/vers/wordpress-lab'
lab_url='https://labo.aminostudio.fr'
lab_database='nom_base_lab_confirme'
stable_zip='/chemin/prive/chronoarchive-2.1.0.zip'
stable_sha256='sha256_du_dossier_de_livraison'
plugin_hold='/chemin/prive/recette-chronoarchive'
wp_lab=(wp --path="$lab_root" --url="$lab_url")

"${wp_lab[@]}" core is-installed
test "$("${wp_lab[@]}" option get home)" = "$lab_url"
test "$("${wp_lab[@]}" config get DB_NAME --type=constant)" = "$lab_database"
"${wp_lab[@]}" eval 'exit( is_multisite() ? 1 : 0 );'
printf '%s  %s\n' "$stable_sha256" "$stable_zip" | sha256sum --check --strict
unzip -t "$stable_zip"

plugin_dir=$("${wp_lab[@]}" eval 'echo WP_PLUGIN_DIR;')
test -d "$plugin_dir/ChronoArchive"
test ! -L "$plugin_dir/ChronoArchive"
test -f "$plugin_dir/ChronoArchive/chronoarchive.php"
test ! -e "$plugin_dir/chronoarchive"
test ! -L "$plugin_dir/chronoarchive"
test -d "$plugin_hold"
test "$(stat -c '%d' "$plugin_hold")" = "$(stat -c '%d' "$plugin_dir")"
test ! -e "$plugin_hold/ChronoArchive"
test ! -L "$plugin_hold/ChronoArchive"
"${wp_lab[@]}" plugin is-active ChronoArchive

"${wp_lab[@]}" plugin deactivate ChronoArchive
mv -T -- "$plugin_dir/ChronoArchive" "$plugin_hold/ChronoArchive"
"${wp_lab[@]}" plugin install "$stable_zip"
test "$("${wp_lab[@]}" plugin get chronoarchive --field=version)" = '2.1.0'
"${wp_lab[@]}" plugin activate chronoarchive
"${wp_lab[@]}" plugin is-active chronoarchive
test -f "$plugin_dir/chronoarchive/chronoarchive.php"
test ! -e "$plugin_dir/ChronoArchive"
```

En multisite, utiliser `--network` pour remplacer une activation faite au niveau réseau. Pour une activation par site, utiliser `--url=<URL-du-site>` sur chacun des sites précédemment activés et rétablir les mêmes périmètres. Identifier tous les sites actifs avant de déplacer le dossier partagé. Tester le site principal et au moins un sous-site distinct, avec un super-administrateur et un administrateur de sous-site. Si un contrôle échoue, interrompre la bascule et suivre la procédure de rollback.

### Vérifier avec un navigateur authentifié

| Contrôle | Résultat attendu |
| --- | --- |
| Administration et visibilité | Une seule instance active, version `2.1.0`, page nº 75 toujours en brouillon, protection active pour un visiteur anonyme. Vérifier le journal PHP, la console et les requêtes du navigateur. |
| Archives et permaliens | Sur la page QA nº 70, vérifier les modes année, mois, semaine, jour, décennie, alphabétique et article par article. Cliquer sur une semaine qui traverse deux années et sur une décennie. Vérifier les limites de la période et un statut HTTP 404 pour une route invalide. Tester les permaliens simples et réécrits sur le clone lorsque le LAB ne peut utiliser qu'une structure. |
| Shortcodes et widgets | Vérifier les trois alias `[chronoarchive]`, `[archives]`, `[arcpromat]`, le widget classique et un bloc Shortcode. Tester les menus déroulants au clavier et sur mobile. Vérifier qu'Annual Archive ne concurrence pas les alias. |
| Options et permissions | Comparer les options et widgets avec l'inventaire. Enregistrer un réglage autorisé, recharger et vérifier la persistance, puis restaurer le réglage de départ. Vérifier que le formulaire et le CSS respectent les capacités WordPress. Conserver la distinction entre une option absente et une option présente à sa valeur par défaut. |
| Visibilité, cache et CPT | Vérifier les restrictions natives sur les archives et les types de publication publics utilisés. Vérifier l'actualisation des comptes après publication puis retrait d'un article de recette autorisé. Faire ce contrôle avec les réglages de cache du LAB. |
| Intégrations PHP | Inventorier dans les thèmes et extensions du LAB les callbacks `getarchives_where` et `getarchives_join`. Un callback qui modifie un fragment historique produit une archive vide avec 2.1.0. Si un callback est requis, vérifier son équivalent sur `posts_where`, `posts_join` ou `pre_get_posts` ciblé avec `chronoarchive_origin`, puis confirmer que les restrictions et les résultats métier restent corrects. |

Consigner la version installée, les résultats par contrôle et les écarts. Donner un verdict humain explicite sur la recette et joindre les preuves sans données sensibles.

## Rollback

1. Garder la protection LAB active et suspendre les nouvelles écritures pendant la restauration. Consigner le dernier état, les changements apportés et les journaux liés à l'échec. Lors d'un échec PHP au démarrage, ajouter `--skip-plugins=chronoarchive` à la commande WP-CLI nécessaire à la désactivation.
2. Pour un rollback des fichiers, désactiver la candidate avec `wp plugin deactivate chronoarchive` dans le même contexte `--path` et `--url`. Sur multisite, appliquer la désactivation au niveau réseau ou à chaque site précédemment activé. Mettre ensuite le dossier `chronoarchive/` de côté hors du dossier des plugins. Restaurer la copie vérifiée de `ChronoArchive/` à son emplacement exact et rétablir le périmètre d'activation précédent. Si la bascule s'est arrêtée avant ou pendant l'installation, vérifier l'état des deux répertoires et de l'activation avant de déplacer des fichiers.
3. Restaurer précisément les options ou contenus modifiés par la recette. Si la cohérence de la base ou des fichiers est incertaine, ou si WordPress ne démarre toujours pas, utiliser la restauration complète du point de sauvegarde vérifié avec l'outil d'hébergement. Rétablir ensemble base, fichiers, configuration et règles de réécriture. Confirmer l'identité de la base et la fenêtre sans écritures avant une restauration complète, qui remplace les données postérieures au point choisi.
4. Après restauration, vérifier le basename `ChronoArchive/chronoarchive.php`, la version bêta relevée, l'activation par site ou réseau, les réglages, les widgets et les contenus. Confirmer que le dossier `chronoarchive/` est absent du dossier des plugins. Purger les caches du LAB si nécessaire. Rejouer l'accès anonyme protégé et les contrôles authentifiés de la page nº 70, des permaliens et du journal PHP. Confirmer le statut brouillon de la page nº 75.
5. Documenter le point restauré, les résultats et le verdict du référent LAB. Conserver la candidate et les journaux à l'identique pour l'analyse de l'incident.
