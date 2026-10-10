"""
One-off migration helper: converts the old per-portal stylesheets into
token-based page styles (assets/css/pages/*.css).

 - drops rules that re-define the application shell (sidebar, topbar ...),
   which now lives in layout.css
 - replaces hard-coded colours with design tokens so dark mode works
"""
import re, sys

SHELL = re.compile(r'^(:root|html|body|\*|\.dashboard-shell\S*|\.sidebar\S*|\.menu-link\S*|\.topbar\S*|\.mobile-menu-btn\S*|'
                   r'\.brand-\S+|\.profile-chip\S*|\.icon-btn\S*|\.content-area\S*|\.dashboard-title\S*|\.avatar-placeholder\S*|'
                   r'\.project-pill\S*|\.logout-link\S*|\.dashboard-main|\.menu-toggle\S*|\.sidebar-menu\S*|\.small-label)(\s.*)?$')

PRIMARY = '#2563eb #1e52b5 #1d4ed8 #3b82f6 #1e40af #0b3b8c #163f8c #1e3a8a #1a56db #2b6cb0 #3182ce #0d47a1 #1565c0 #1976d2'.split()
PRIMARY_SOFT = '#eff6ff #dbeafe #e0ecff #eef6ff #e8f0fe #f1f5ff #cfe2ff #e0e7ff #eef2ff #ebf4ff #e3f2fd #bfdbfe #c7d2fe #ebf8ff #f0f7ff #e6f0ff'.split()
SUCCESS = '#16a34a #15803d #22c55e #059669 #10b981 #047857 #0f766e #166534 #065f46 #2e7d32 #38a169'.split()
SUCCESS_SOFT = '#dcfce7 #d1fae5 #ecfdf5 #f0fdf4 #bbf7d0 #a7f3d0 #e8f5e9 #c6f6d5'.split()
DANGER = '#dc2626 #ef4444 #b91c1c #c92a2a #991b1b #e11d48 #e53e3e #c53030 #d32f2f #f44336'.split()
DANGER_SOFT = '#fee2e2 #fef2f2 #fecaca #fff1f2 #ffebee #fed7d7 #fff5f5'.split()
WARNING = '#d97706 #f59e0b #b45309 #92400e #ea580c #f97316 #c2410c #dd6b20 #ed8936 #f57c00'.split()
WARNING_SOFT = '#fef3c7 #fffbeb #fde68a #ffedd5 #fff7ed #fefce8 #fef9c3 #fff3e0 #feebc8'.split()
INFO = '#0284c7 #0369a1 #0ea5e9 #0891b2 #06b6d4'.split()
INFO_SOFT = '#e0f2fe #f0f9ff #cffafe #ecfeff'.split()
WHITE = '#fff #ffffff white'.split()
SURFACE2 = '#f8fafc #f9fafb #fafafa #f8f9fa #f4f7fb #f5f7fa #f7f9fc #fbfcfe #fcfcfd #f6f8fb #f7fafc #f9fbfd'.split()
SURFACE3 = '#f1f5f9 #f3f4f6 #eef4fb #edf2f7 #eef2f7 #e9eef5 #f0f4f8 #eceff4 #f2f4f7 #eef1f6'.split()
BORDER = '#e5e7eb #e2e8f0 #d1d5db #cbd5e1 #dfe3e8 #e4e7ec #dde3ea #e6ebf1 #d9e2ec #cbd2d9'.split()
TEXT_STRONG = '#111827 #0f172a #102a43 #1f2937 #1e293b #0f1f3a #1a202c #2d3748 #212529 #000 #000000'.split()
TEXT = '#334155 #374151 #4a5568 #243b53'.split()
TEXT_MED = '#475569 #4b5563 #52606d #616e7c'.split()
TEXT_MUTED = '#64748b #6b7280 #94a3b8 #9ca3af #718096 #a0aec0 #829ab1 #627d98'.split()

BG_PROPS = ('background', 'background-color')
BORDER_PROPS = ('border', 'border-top', 'border-bottom', 'border-left', 'border-right', 'border-color', 'outline',
                'border-top-color', 'border-bottom-color', 'border-left-color', 'border-right-color')

def mapper(prop):
    prop = prop.lower()
    def repl(m):
        c = m.group(0).lower()
        if c in PRIMARY: return 'var(--primary)'
        if c in PRIMARY_SOFT: return 'var(--primary-soft)'
        if c in SUCCESS: return 'var(--success)'
        if c in SUCCESS_SOFT: return 'var(--success-soft)'
        if c in DANGER: return 'var(--danger)'
        if c in DANGER_SOFT: return 'var(--danger-soft)'
        if c in WARNING: return 'var(--warning)'
        if c in WARNING_SOFT: return 'var(--warning-soft)'
        if c in INFO: return 'var(--info)'
        if c in INFO_SOFT: return 'var(--info-soft)'
        if prop == 'color' or prop == 'fill' or prop == '-webkit-text-fill-color':
            if c in TEXT_STRONG: return 'var(--text-strong)'
            if c in TEXT: return 'var(--text)'
            if c in TEXT_MED: return 'var(--text-medium)'
            if c in TEXT_MUTED: return 'var(--text-muted)'
            return m.group(0)
        if prop in BORDER_PROPS or prop.startswith('border'):
            if c in BORDER or c in SURFACE3 or c in SURFACE2: return 'var(--border)'
            if c in WHITE: return 'var(--surface)'
            if c in TEXT_MUTED: return 'var(--border-strong)'
            return m.group(0)
        if prop in BG_PROPS or prop.startswith('background'):
            if c in WHITE: return 'var(--surface)'
            if c in SURFACE2: return 'var(--surface-2)'
            if c in SURFACE3 or c in BORDER: return 'var(--surface-3)'
            if c in TEXT_STRONG: return 'var(--text-strong)'
            return m.group(0)
        return m.group(0)
    return repl

COLOR = re.compile(r'#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b|\bwhite\b')

def convert_decls(body):
    out = []
    for decl in body.split(';'):
        if ':' not in decl:
            out.append(decl); continue
        prop, val = decl.split(':', 1)
        p = prop.strip()
        if p.startswith('--'):
            out.append(decl); continue
        val = COLOR.sub(mapper(p), val)
        out.append(prop + ':' + val)
    return ';'.join(out)

def process(css):
    css = re.sub(r'/\*.*?\*/', '', css, flags=re.S)
    out, i, n = [], 0, len(css)
    while i < n:
        j = css.find('{', i)
        if j == -1: break
        head = css[i:j].strip()
        if head.startswith('@media') or head.startswith('@supports'):
            depth, k = 1, j + 1
            while depth and k < n:
                if css[k] == '{': depth += 1
                elif css[k] == '}': depth -= 1
                k += 1
            inner = process(css[j+1:k-1])
            if inner.strip():
                out.append(head + ' {\n' + inner + '}\n')
            i = k; continue
        if head.startswith('@keyframes') or head.startswith('@font-face') or head.startswith('@import'):
            depth, k = 1, j + 1
            while depth and k < n:
                if css[k] == '{': depth += 1
                elif css[k] == '}': depth -= 1
                k += 1
            out.append(css[i:k].strip() + '\n'); i = k; continue
        k = css.find('}', j)
        body = css[j+1:k]
        sels = [s.strip() for s in head.split(',') if s.strip()]
        keep = [s for s in sels if not SHELL.match(s)]
        if keep:
            decls = convert_decls(body).strip()
            out.append(',\n'.join(keep) + ' {\n    ' + re.sub(r'\s*;\s*', ';\n    ', decls).rstrip() + '\n}\n')
        i = k + 1
    return '\n'.join(out)

src, dst, title = sys.argv[1], sys.argv[2], sys.argv[3]
css = process(open(src).read())
header = ('/* ==========================================================================\n'
          '   ' + title + ' page styles (token-based; works in light and dark mode).\n'
          '   Shared layout and components live in layout.css / components.css.\n'
          '   ========================================================================== */\n\n')
open(dst, 'w').write(header + css)
