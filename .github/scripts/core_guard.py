#!/usr/bin/env python3
"""
core_guard.py - Vérification de l'intégrité des fichiers Core et rapport de validation (PR + Discord).
Projet R310.
"""

import os
import re
import sys
import json
import subprocess
import urllib.request
import urllib.error
from datetime import datetime, timezone

# 1. Définition des fichiers protégés (Core)
PROTECTED_PATTERNS = [
    r"^back/core/",
    r"^back/db/Database\.php$",
    r"^back/db/migrations/001_MLR3\.sql$",
    r"^front/js/router/",
    r"^front/js/modules/module\.js$",
    r"^front/js/modules/module_loader\.js$",
    r"^dev-router\.php$",
    r"^\.github/workflows/",
    r"(^|/)\.env($|\.local$)",
]

def is_protected(filepath: str) -> bool:
    for pattern in PROTECTED_PATTERNS:
        if re.search(pattern, filepath):
            return True
    return False

def get_git_diff_files() -> list[str]:
    event_name = os.getenv("GITHUB_EVENT_NAME", "local")
    base_ref = os.getenv("GITHUB_BASE_REF", "")
    before_sha = os.getenv("GITHUB_EVENT_BEFORE", "")
    
    files = set()

    try:
        if event_name == "pull_request" and base_ref:
            # Récupération de la référence de base
            subprocess.run(["git", "fetch", "origin", base_ref, "--depth=1"], check=False, capture_output=True)
            res = subprocess.run(["git", "diff", "--name-only", f"origin/{base_ref}...HEAD"], capture_output=True, text=True, check=True)
            files = set(filter(None, res.stdout.strip().splitlines()))
        else:
            # Événement push ou exécution locale
            if before_sha and before_sha != "0" * 40:
                res = subprocess.run(["git", "diff", "--name-only", before_sha, "HEAD"], capture_output=True, text=True, check=False)
                if res.returncode == 0 and res.stdout.strip():
                    files = set(filter(None, res.stdout.strip().splitlines()))
            
            if not files:
                # Repli sur le dernier commit
                res = subprocess.run(["git", "diff", "--name-only", "HEAD~1", "HEAD"], capture_output=True, text=True, check=False)
                if res.returncode == 0 and res.stdout.strip():
                    files = set(filter(None, res.stdout.strip().splitlines()))
                else:
                    # Si pas de commit parent (ex: repo neuf ou working directory)
                    res = subprocess.run(["git", "status", "--porcelain"], capture_output=True, text=True, check=False)
                    for line in res.stdout.splitlines():
                        parts = line.strip().split(maxsplit=1)
                        if len(parts) == 2:
                            files.add(parts[1])
    except Exception as e:
        print(f"[CoreGuard] Erreur lors de l'exécution de git diff: {e}", file=sys.stderr)

    return sorted(list(files))

def get_branch_name() -> str:
    # 1. GITHUB_HEAD_REF si PR
    head_ref = os.getenv("GITHUB_HEAD_REF", "")
    if head_ref:
        return head_ref
    
    # 2. GITHUB_REF_NAME si push
    ref_name = os.getenv("GITHUB_REF_NAME", "")
    if ref_name:
        return ref_name
    
    # 3. Commande git locale
    try:
        res = subprocess.run(["git", "rev-parse", "--abbrev-ref", "HEAD"], capture_output=True, text=True, check=True)
        return res.stdout.strip()
    except Exception:
        return "unknown"

def get_commit_message() -> str:
    try:
        res = subprocess.run(["git", "log", "-1", "--pretty=%B"], capture_output=True, text=True, check=True)
        return res.stdout.strip()
    except Exception:
        return ""

def generate_markdown_report(
    is_violation: bool,
    branch_name: str,
    actor: str,
    event_name: str,
    pr_number: str,
    pr_url: str,
    all_files: list[str],
    core_files: list[str],
    module_names: list[str],
    override_applied: bool,
) -> str:
    status_icon = "❌" if is_violation else "✅"
    status_text = "ÉCHEC — Fichiers protégés modifiés sans autorisation" if is_violation else "SUCCÈS — Intégrité Core respectée"

    if override_applied:
        core_status_badge = "⚠️ **Dérogation accordée** (`[allow-core]` ou branche `core/*`)"
    elif is_violation:
        core_status_badge = "❌ **Interdit** (fichiers protégés touchés depuis une branche non-core)"
    else:
        core_status_badge = "✅ **Conforme** (aucun fichier Core modifié)"

    event_display = f"Pull Request [#{pr_number}]({pr_url})" if pr_number and pr_url else (f"PR #{pr_number}" if pr_number else event_name)

    modules_str = ", ".join(f"`{m}`" for m in module_names) if module_names else "*Aucun module métier direct*"

    lines = [
        "<!-- r310-core-guard-report -->",
        f"## {status_icon} Rapport de Validation & Contrôle d'Intégrité Core",
        "",
        "### 📊 Résumé de l'analyse",
        "",
        "| Critère | Détail |",
        "| :--- | :--- |",
        f"| **Résultat global** | {status_icon} **{status_text}** |",
        f"| **Vérification Core** | {core_status_badge} |",
        f"| **Branche** | `{branch_name}` |",
        f"| **Auteur** | @{actor} |",
        f"| **Événement** | {event_display} |",
        f"| **Fichiers modifiés au total** | {len(all_files)} |",
        f"| **Fichiers protégés détectés** | {len(core_files)} |",
        f"| **Modules métier impactés** | {modules_str} |",
        "",
    ]

    if core_files:
        lines.append("### 🛡️ Fichiers protégés détectés dans ce commit/PR")
        lines.append("")
        for f in core_files:
            prefix = "🔴" if is_violation else "🟡"
            lines.append(f"- {prefix} `{f}`")
        lines.append("")
        
        if is_violation:
            lines.extend([
                "> [!CAUTION]",
                "> **Règle d'or du projet R310 :**",
                "> Il est strictement interdit de modifier les fichiers du noyau (`back/core/`, `back/db/Database.php`, `front/js/router/`, etc.) depuis une branche de fonctionnalité.",
                "> Toute la logique métier doit être placée exclusivement dans `back/modules/<domaine>/` ou `front/js/modules/<domaine>/`.",
                "> ",
                "> 👉 **Pour corriger cette erreur :**",
                "> 1. Déplacez vos modifications spécifiques dans le dossier de votre module.",
                "> 2. Annulez les modifications sur les fichiers `core/` (`git checkout origin/main -- back/core/ ...`).",
                "> 3. Si une modification du noyau est indispensable, concertez l'équipe et travaillez sur une branche `core/*`.",
                "",
            ])
        else:
            lines.extend([
                "> [!NOTE]",
                "> Des fichiers protégés ont été modifiés, mais cette modification est autorisée sur cette branche ou via dérogation.",
                "",
            ])
    else:
        lines.extend([
            "> [!TIP]",
            "> **Intégrité parfaite :** Aucun fichier protégé du noyau n'a été altéré. Toutes les modifications sont confinées aux modules ou à la documentation.",
            "",
        ])

    lines.extend([
        "---",
        f"*Rapport généré automatiquement à {datetime.now(timezone.utc).strftime('%Y-%m-%d %H:%M:%S UTC')} par le workflow Core Guard.*",
    ])

    return "\n".join(lines)

def post_or_update_pr_comment(token: str, repo: str, pr_number: str, report_body: str):
    if not token or not repo or not pr_number:
        print("[CoreGuard] Informations PR manquantes pour le commentaire (passé).")
        return

    headers = {
        "Authorization": f"Bearer {token}",
        "Accept": "application/vnd.github+json",
        "User-Agent": "R310-CoreGuard-Bot",
    }

    comments_url = f"https://api.github.com/repos/{repo}/issues/{pr_number}/comments"

    try:
        # 1. Chercher un commentaire existant avec notre marqueur
        req = urllib.request.Request(comments_url, headers=headers, method="GET")
        with urllib.request.urlopen(req) as resp:
            comments = json.loads(resp.read().decode("utf-8"))

        existing_comment_id = None
        for c in comments:
            if "<!-- r310-core-guard-report -->" in c.get("body", ""):
                existing_comment_id = c.get("id")
                break

        # 2. Mettre à jour ou créer
        if existing_comment_id:
            update_url = f"https://api.github.com/repos/{repo}/issues/comments/{existing_comment_id}"
            data = json.dumps({"body": report_body}).encode("utf-8")
            req = urllib.request.Request(update_url, data=data, headers=headers, method="PATCH")
            with urllib.request.urlopen(req) as resp:
                print(f"[CoreGuard] Commentaire PR #{pr_number} mis à jour avec succès (ID: {existing_comment_id}).")
        else:
            data = json.dumps({"body": report_body}).encode("utf-8")
            req = urllib.request.Request(comments_url, data=data, headers=headers, method="POST")
            with urllib.request.urlopen(req) as resp:
                print(f"[CoreGuard] Nouveau commentaire posté sur la PR #{pr_number}.")

    except Exception as e:
        print(f"[CoreGuard] Erreur lors de l'envoi du commentaire PR: {e}", file=sys.stderr)

def send_discord_notification(
    webhook_url: str,
    is_violation: bool,
    branch_name: str,
    actor: str,
    event_name: str,
    pr_number: str,
    pr_url: str,
    commit_sha: str,
    all_files: list[str],
    core_files: list[str],
    module_names: list[str],
    run_url: str,
):
    if not webhook_url:
        print("[CoreGuard] DISCORD_WEBHOOK non configuré. Notification Discord ignorée.")
        return

    # Vert : 0x28B870 (2668656) / Rouge : 0xD13627 (13710887)
    color = 13710887 if is_violation else 2668656
    status_word = "ÉCHEC DU CONTRÔLE CORE" if is_violation else "VALIDATION RÉUSSIE"
    status_icon = "❌" if is_violation else "✅"

    pr_str = f"PR #{pr_number}" if pr_number else f"Push ({commit_sha[:7]})"
    target_url = pr_url if pr_url else run_url

    title = f"{status_icon} [R310] {status_word} — {pr_str}"

    if is_violation:
        description = (
            f"**Alerte Intégrité :** Des fichiers protégés du noyau ont été modifiés "
            f"depuis la branche non-autorisée `{branch_name}` !\n"
            f"[Consulter le rapport complet]({target_url})"
        )
    else:
        description = (
            f"Toutes les vérifications d'intégrité sont conformes.\n"
            f"[Consulter le rapport complet]({target_url})"
        )

    # Formatage de la liste des fichiers core
    if core_files:
        core_files_text = "\n".join(f"• `{f}`" for f in core_files[:6])
        if len(core_files) > 6:
            core_files_text += f"\n*...et {len(core_files) - 6} autre(s)*"
    else:
        core_files_text = "✅ Aucun fichier protégé altéré"

    modules_text = ", ".join(module_names) if module_names else "Aucun"

    payload = {
        "username": "R310 CI Bot",
        "avatar_url": "https://raw.githubusercontent.com/github/explore/main/topics/php/php.png",
        "embeds": [
            {
                "title": title,
                "url": target_url,
                "description": description,
                "color": color,
                "fields": [
                    {
                        "name": "👤 Auteur",
                        "value": f"`{actor}`",
                        "inline": True,
                    },
                    {
                        "name": "🌿 Branche",
                        "value": f"`{branch_name}`",
                        "inline": True,
                    },
                    {
                        "name": "📦 Modules impactés",
                        "value": modules_text,
                        "inline": True,
                    },
                    {
                        "name": f"🛡️ Fichiers Core ({len(core_files)})",
                        "value": core_files_text,
                        "inline": False,
                    },
                ],
                "footer": {
                    "text": "Campus 3 • R310 Project CI",
                },
                "timestamp": datetime.now(timezone.utc).isoformat(),
            }
        ]
    }

    try:
        data = json.dumps(payload).encode("utf-8")
        req = urllib.request.Request(
            webhook_url,
            data=data,
            headers={
                "Content-Type": "application/json",
                "User-Agent": "R310-CoreGuard-Bot",
            },
            method="POST",
        )
        with urllib.request.urlopen(req) as resp:
            print("[CoreGuard] Notification Discord transmise avec succès.")
    except Exception as e:
        print(f"[CoreGuard] Impossible d'envoyer la notification Discord: {e}", file=sys.stderr)

def main():
    print("=== Démarrage de Core Guard (R310) ===")

    all_files = get_git_diff_files()
    core_files = [f for f in all_files if is_protected(f)]

    branch_name = get_branch_name()
    commit_msg = get_commit_message()
    actor = os.getenv("GITHUB_ACTOR", os.getenv("USERNAME", os.getenv("USER", "local_user")))
    event_name = os.getenv("GITHUB_EVENT_NAME", "push")
    pr_number = os.getenv("PR_NUMBER", "")
    pr_url = os.getenv("PR_URL", "")
    commit_sha = os.getenv("GITHUB_SHA", "HEAD")
    server_url = os.getenv("GITHUB_SERVER_URL", "https://github.com")
    repository = os.getenv("GITHUB_REPOSITORY", "")
    run_id = os.getenv("GITHUB_RUN_ID", "")
    run_url = f"{server_url}/{repository}/actions/runs/{run_id}" if repository and run_id else server_url

    # Extraction des modules impactés
    module_names = set()
    for f in all_files:
        m = re.match(r"^(?:back|front/js)/modules/([^/]+)", f)
        if m:
            module_names.add(m.group(1))
    sorted_modules = sorted(list(module_names))

    # Vérification des autorisations
    # 1. Branche core/*
    is_core_branch = bool(re.match(r"^core/", branch_name))
    # 2. Dérogation explicite dans le commit
    has_allow_override = "[allow-core]" in commit_msg.lower() or os.getenv("ALLOW_CORE_OVERRIDE", "").lower() == "true"

    is_violation = False
    override_applied = False

    if core_files:
        if is_core_branch or has_allow_override:
            override_applied = True
            print(f"[CoreGuard] Détection de {len(core_files)} fichier(s) core, mais autorisation accordée (branche core: {is_core_branch}, override: {has_allow_override}).")
        else:
            is_violation = True
            print(f"[CoreGuard] ALERTE : {len(core_files)} fichier(s) core modifié(s) depuis la branche non-core '{branch_name}' !", file=sys.stderr)
            for f in core_files:
                print(f"  - {f}", file=sys.stderr)
    else:
        print("[CoreGuard] Aucun fichier core modifié. Intégrité vérifiée.")

    # 1. Génération du rapport Markdown
    report = generate_markdown_report(
        is_violation=is_violation,
        branch_name=branch_name,
        actor=actor,
        event_name=event_name,
        pr_number=pr_number,
        pr_url=pr_url,
        all_files=all_files,
        core_files=core_files,
        module_names=sorted_modules,
        override_applied=override_applied,
    )

    # Sauvegarde locale du rapport
    report_file = os.getenv("REPORT_FILE", "core_guard_report.md")
    with open(report_file, "w", encoding="utf-8") as f:
        f.write(report)
    print(f"[CoreGuard] Rapport écrit dans {report_file}")

    # Ajout au GitHub Step Summary si disponible
    step_summary = os.getenv("GITHUB_STEP_SUMMARY")
    if step_summary:
        try:
            with open(step_summary, "a", encoding="utf-8") as f:
                f.write(report + "\n")
            print("[CoreGuard] Rapport ajouté à GITHUB_STEP_SUMMARY.")
        except Exception as e:
            print(f"[CoreGuard] Erreur écriture GITHUB_STEP_SUMMARY: {e}", file=sys.stderr)

    # 2. Commentaire sur la PR
    gh_token = os.getenv("GITHUB_TOKEN", "")
    if event_name == "pull_request" and pr_number:
        post_or_update_pr_comment(gh_token, repository, pr_number, report)

    # 3. Notification Discord
    discord_webhook = os.getenv("DISCORD_WEBHOOK", "")
    send_discord_notification(
        webhook_url=discord_webhook,
        is_violation=is_violation,
        branch_name=branch_name,
        actor=actor,
        event_name=event_name,
        pr_number=pr_number,
        pr_url=pr_url,
        commit_sha=commit_sha,
        all_files=all_files,
        core_files=core_files,
        module_names=sorted_modules,
        run_url=run_url,
    )

    # 4. Décision finale
    if is_violation:
        print("\n[CoreGuard] ❌ ÉCHEC DU CHECK : Des fichiers Core protégés ont été modifiés sans autorisation.", file=sys.stderr)
        sys.exit(1)
    else:
        print("\n[CoreGuard] ✅ SUCCÈS DU CHECK : Tous les critères sont validés.")
        sys.exit(0)

if __name__ == "__main__":
    main()
