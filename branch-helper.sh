#!/usr/bin/env bash
set -euo pipefail

if [[ $(git rev-parse --is-inside-work-tree 2>/dev/null || echo "false") != "true" ]]; then
  echo "Ce script doit être lancé depuis la racine d'un dépôt git."
  exit 1
fi

if [[ -n $(git status --porcelain) ]]; then
  echo "Ton espace de travail n'est pas propre. Commit ou stash les changements avant d'exécuter le script."
  git status --short
  exit 1
fi

branch_type=${1:-feature}
branch_suffix=${2:-}

if [[ "$branch_type" != "feature" && "$branch_type" != "fix" ]]; then
  echo "Usage : $0 [feature|fix] <nom-clair>"
  exit 1
fi

if [[ -z "$branch_suffix" ]]; then
  echo "Usage : $0 [feature|fix] <nom-clair>"
  exit 1
fi

branch_name="${branch_type}/${branch_suffix}"

echo "Mise à jour de dev..."
git checkout dev
git pull --ff-only

echo "Création de la branche $branch_name ..."
git checkout -b "$branch_name"

cat <<'EOF'
Rappels :
- Reste sur cette branche jusqu'à ce que la fonctionnalité soit terminée.
- Lance les tests (`composer test`, `npm run test`, etc.) puis le lint avant de committer.
- Utilise un commit clair : type + description (ex : feat: ajouter la connexion via OTP).
- Pousse la branche : git push origin HEAD. Ouvre ensuite une Merge Request vers dev.
- Ne merge pas directement sur dev/main : attends la revue, puis merge via MR, puis rebase (si besoin).

Besoin d'aide pour la suite ? Dis-moi le type de modification que tu veux apporter.
EOF
