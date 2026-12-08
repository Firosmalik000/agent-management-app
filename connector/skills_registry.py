"""Read-only master skill discovery and deterministic objective matching."""
from pathlib import Path
import re


FRONTMATTER_RE = re.compile(r'^---\s*\n(.*?)\n---\s*\n?', re.DOTALL)
WORD_RE = re.compile(r'[a-z0-9][a-z0-9_-]{1,}')

CATEGORY_HINTS = {
    'frontend-craft': 'design',
    'creative-studio': 'creative',
    'content-suite': 'writing',
    'laravel-suite': 'engineering',
    'backend-engineering': 'engineering',
    'code-quality': 'quality',
    'security-engineering': 'security',
    'project-governance': 'governance',
    'benson-project': 'domain',
    'find-skills': 'meta',
    'automation': 'automation',
}


def default_skill_roots(home=None):
    base = Path(home or Path.home())
    roots = [
        ('codex', base / '.codex' / 'skills'),
        ('shared', base / '.agents' / 'skills'),
        ('antigravity', base / '.gemini' / 'config' / 'skills'),
        ('builtin', base / '.gemini' / 'antigravity' / 'builtin' / 'skills'),
    ]
    plugins_dir = base / '.gemini' / 'config' / 'plugins'
    if plugins_dir.is_dir():
        for plugin in sorted(plugins_dir.iterdir()):
            skill_dir = plugin / 'skills'
            if skill_dir.is_dir():
                roots.append((f'plugin:{plugin.name}', skill_dir))
    return roots


def _parse_frontmatter(text):
    match = FRONTMATTER_RE.match(text)
    if not match:
        return {}, text
    meta = {}
    for line in match.group(1).splitlines():
        if ':' not in line:
            continue
        key, value = line.split(':', 1)
        meta[key.strip().lower()] = value.strip().strip('"').strip("'")
    body = text[match.end():]
    return meta, body


def _keywords_for(slug, description):
    raw = f'{slug.replace("-", " ")} {description.lower()}'
    tokens = []
    for token in WORD_RE.findall(raw):
        if len(token) >= 3 and token not in tokens:
            tokens.append(token)
        if len(tokens) >= 24:
            break
    return tokens


def discover_skills(roots=None, max_excerpt_chars=600):
    """Discover installed skills without modifying files or executing hooks."""
    discovered = []
    seen = set()
    for ecosystem, root_path in (roots if roots is not None else default_skill_roots()):
        root = Path(root_path)
        if not root.is_dir():
            continue
        for entry in sorted(root.iterdir(), key=lambda p: p.name):
            if entry.name.startswith('.') or not entry.is_dir():
                continue
            skill_file = entry / 'SKILL.md'
            if not skill_file.is_file():
                continue
            try:
                content = skill_file.read_text(encoding='utf-8', errors='replace')
            except OSError:
                continue
            meta, body = _parse_frontmatter(content)
            slug = (meta.get('name') or entry.name).strip()[:120]
            if not slug or (slug, ecosystem) in seen:
                continue
            seen.add((slug, ecosystem))
            description = (meta.get('description') or '').strip()[:500]
            excerpt = ' '.join(body.strip().split())[:max_excerpt_chars]
            discovered.append({
                'slug': slug,
                'name': slug.replace('-', ' ').replace('_', ' ').title(),
                'description': description,
                'source_ecosystem': ecosystem,
                'source_path': str(skill_file),
                'category': CATEGORY_HINTS.get(slug, 'specialist'),
                'trigger_keywords': _keywords_for(slug, description),
                'instructions_excerpt': excerpt,
                'read_only': True,
            })
    return discovered


def match_skills(skills, objective, limit=3):
    """Score skills deterministically against a plain-text objective."""
    terms = set(WORD_RE.findall((objective or '').lower()))
    if not terms:
        return []
    ranked = []
    for skill in skills:
        slug_parts = set(WORD_RE.findall(skill.get('slug', '').lower()))
        kw_parts = set(skill.get('trigger_keywords') or [])
        overlap = terms & (slug_parts | kw_parts)
        if not overlap:
            continue
        score = len(terms & slug_parts) * 3 + len(overlap)
        ranked.append((score, skill.get('slug', ''), skill))
    ranked.sort(key=lambda item: (-item[0], item[1]))
    return [item[2] for item in ranked[:limit]]
