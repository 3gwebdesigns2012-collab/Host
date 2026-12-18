#!/usr/bin/env python3
"""Faithful port of Laravel 12 BladeCompiler::compileStatements (including the paren-balancing
extension loop and the "swallow next match" rule) to find directives that would compile into
invalid PHP. The sandbox has no PHP, so this is the closest we can get to `php -l` locally."""
import re, sys, glob

RE = re.compile(r"\B@(@?\w+(?:::\w+)?)([ \t]*)(\( ([\S\s]*?) \))?", re.X)
OPENERS = {'if': 'endif', 'unless': 'endunless', 'isset': 'endisset', 'empty': 'endempty', 'foreach': 'endforeach', 'for': 'endfor', 'while': 'endwhile', 'forelse': 'endforelse'}
CLOSERS = {v: k for k, v in OPENERS.items()}
CLOSERS.update({'endcan': 'can', 'endcannot': 'cannot', 'endauth': 'auth', 'endguest': 'guest', 'endenv': 'env', 'endproduction': 'production'})


def even_parens(s: str) -> bool:
    depth = 0
    for ch in s:
        if ch == '(':
            depth += 1
        elif ch == ')':
            depth -= 1
    return depth == 0


def compile_statements(template: str):
    matches = list(RE.finditer(template))
    out = []
    pos = 0
    i = 0
    swallowed = []
    while i < len(matches):
        m = matches[i]
        text = m.group(0)
        name = m.group(1)
        # extension loop
        guard = 0
        while m.group(4) is not None and text.endswith(')') and not even_parens(text):
            guard += 1
            if guard > 50:
                break
            after = template[m.end():] if text == m.group(0) else template.split(text, 1)[1] if text in template else template
            # emulate Str::after($template, $match[0])
            idx = template.find(text)
            if idx == -1:
                break
            after = template[idx + len(text):]
            rest = after.split(')', 1)[0]
            if i + 1 < len(matches) and (rest + ')') and matches[i + 1].group(0) in (rest + ')'):
                swallowed.append((matches[i + 1].group(0), matches[i + 1].start()))
                # remove next match from list
                del matches[i + 1]
            text = text + rest + ')'
        out.append((m.start(), m.end() if text == m.group(0) else template.find(text) + len(text), name, text))
        i += 1
    return out, swallowed


def compile_file(path: str):
    src = open(path, encoding='utf-8').read()
    src = re.sub(r'\{\{--[\S\s]*?--\}\}', '', src)
    php_blocks = []

    def store_php(m):
        php_blocks.append(m.group(1))
        return f"@__raw_block_{len(php_blocks) - 1}_@"
    src = re.sub(r'(?<!@)@php([\S\s]*?)@endphp', store_php, src)
    statements, swallowed = compile_statements(src)
    php = ''
    pos = 0
    for (s, e, name, text) in statements:
        php += src[pos:s]
        arg = RE.match(text)
        expr = arg.group(4) if arg and arg.group(4) is not None else ''
        if name in OPENERS:
            php += f"<?php {name}({expr}): ?>"
        elif name in ('else', 'break', 'continue'):
            php += f"<?php {name}; ?>"
        elif name == 'elseif':
            php += f"<?php elseif({expr}): ?>"
        elif name in CLOSERS:
            php += f"<?php {name}; ?>"
        elif name in ('include', 'includeIf'):
            php += f"<?php echo $__env->make({expr}, \\Illuminate\\Support\\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?>"
        else:
            php += f"<?php /* {name} */ ?>" if expr == '' else f"<?php /* {name}({expr}) */ ?>"
        pos = e
    php += src[pos:]
    # validate control-structure balance over the generated PHP (ignoring raw php blocks & echos)
    depth = []
    problems = []
    for mm in re.finditer(r'<\?php (if|foreach|for|while|elseif|else|endif|endforeach|endfor|endwhile|unless|endunless|isset|endisset|empty|endempty)\b', php):
        tok = mm.group(1)
        if tok in ('if', 'foreach', 'for', 'while', 'unless', 'isset', 'empty'):
            depth.append((tok, php.count('\n', 0, mm.start()) + 1))
        elif tok in ('endif', 'endforeach', 'endfor', 'endwhile', 'endunless', 'endisset', 'endempty'):
            if not depth:
                problems.append(f"compiled line {php.count(chr(10),0,mm.start())+1}: {tok} without opener")
            else:
                o, ol = depth.pop()
                if OPENERS.get(o) != tok:
                    problems.append(f"compiled line {php.count(chr(10),0,mm.start())+1}: {tok} closes {o} opened at compiled line {ol}")
    for o, ol in depth:
        problems.append(f"compiled line {ol}: {o} never closed")
    return problems, swallowed


def main():
    bad = 0
    for path in sorted(glob.glob('resources/views/**/*.blade.php', recursive=True)):
        problems, swallowed = compile_file(path)
        if problems or swallowed:
            bad += 1
            print(path)
            for p in problems:
                print('   ', p)
            for s in swallowed:
                print('    SWALLOWED directive:', s[0][:60], 'at offset', s[1])
    print('files with problems:', bad)
    sys.exit(1 if bad else 0)


if __name__ == '__main__':
    main()
