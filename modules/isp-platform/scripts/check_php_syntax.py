#!/usr/bin/env python3
"""PHP syntax check without PHP (tree-sitter-php). Mirrors CI's `php -l` lint step for sandboxes lacking PHP."""
import glob, re, sys
from tree_sitter import Language, Parser
import tree_sitter_php as tsp

# Test helpers that shadow a method of PHPUnit's Assert/TestCase or Laravel's Testing TestCase. A `private` helper that
# shadows a public method ("Access level ... must be public") or any override of a final PHPUnit Assert method ("Cannot
# override final method") is a fatal error at include time: PHPUnit dies before a single test runs and the CI log does
# not name the file clearly. Both happened in CI (callback(), call()), so those names are checked here before PHP runs.
RESERVED_TEST_METHODS = set("""
    callback anything anythingElse containsEqual containsOnly containsOnlyInstancesOf countOf directoryExists equalTo equalToCanonicalizing
    fileExists greaterThan greaterThanOrEqual identicalTo isEmpty isFalse isInstanceOf isJson isNan isNewerThan isNull isOlderThan isTrue isType
    lessThan lessThanOrEqual logicalAnd logicalNot logicalOr logicalXor matchesRegularExpression not objectEquals objectHasProperty sameSize
    stringContains stringEndsWith stringEqualsFile stringStartsWith throwsException classHasAttribute objectHasAttribute arrayHasKey contains
    setUp setUpBeforeClass tearDown tearDownAfterClass createApplication refreshApplication flushSessionState
    withoutExceptionHandling withExceptionHandling withoutEvents withFaker withSession withCookies withUnencryptedCookies withCookie withHeader withHeaders
    withToken withBasicAuth withMiddleware withoutMiddleware skipMiddleware skipMiddlewares call get post put patch delete options head json jsonGet jsonPost
    jsonPut jsonPatch jsonDelete followingRedirects from actingAs be logout assertAuthenticated assertGuest artisan serve testResponse instance app
    environment expectsOutput expectsOutputToContain doesntExpectOutput expectsQuestion expectsChoice expectsConfirmation expectsTable doesNotExpectOutput
    runCommand travel travelBack travelTo freezeTime freezeSecond travelToNow queueFake eventFake mailFake notificationFake storageFake pushFake busFake
    mock partialMock spy mockConsoleOutput withoutMockeryConsoleOutput forgetMockedRateLimiter withMockeryConsoleOutput
    getRawBody getRawContent getParameters hasHeader getHeader getHeaders getParameter registerValidator registerModel registerCollection
""".split())


def test_helper_collisions(path):
    """Test-class helpers declared `private` whose name is a public method of the Laravel/PHPUnit test case (a fatal at include time)."""
    source = open(path, encoding='utf-8', errors='replace').read()
    problems = []
    if not path.startswith('tests/') or 'TestCase' not in source:
        return problems
    for cls in re.finditer(r'\b(?:final\s+|abstract\s+)?class\s+(\w+)[^{]*\{', source):
        start = cls.end(); depth = 1; i = start
        while i < len(source) and depth:
            depth += {'{': 1, '}': -1}.get(source[i], 0); i += 1
        for m in re.finditer(r'\n\s+((?:(?:public|private|protected|static|final|abstract)\s+)+)function\s+(\w+)\s*\(', source[start:i]):
            mods, name = m.group(1).lower(), m.group(2)
            if name in RESERVED_TEST_METHODS and 'private' in mods and name not in ('setUp', 'tearDown'):
                problems.append(f'{cls.group(1)}::{name}() is private but {name}() is a public method of the Laravel/PHPUnit test case')
    return problems


parser = Parser(Language(tsp.language_php()))
files = sorted(set(glob.glob('app/**/*.php', recursive=True) + glob.glob('public/**/*.php', recursive=True)
                    + glob.glob('public_html/**/*.php', recursive=True) + glob.glob('routes/*.php')
                    + glob.glob('database/**/*.php', recursive=True) + glob.glob('tests/**/*.php', recursive=True)
                    + glob.glob('bootstrap/*.php') + glob.glob('config/*.php') + glob.glob('.github/deploy/*.php')))
bad = []
for path in files:
    tree = parser.parse(open(path, 'rb').read())
    def walk(n):
        if n.type == 'ERROR' or n.is_missing:
            return True
        return any(walk(c) for c in n.children)
    if walk(tree.root_node):
        bad.append(path)
    # tree-sitter accepts redeclared methods; PHP does not ("Cannot redeclare method"), so check names per class.
    source = open(path, encoding='utf-8', errors='replace').read()
    for cls in re.finditer(r'\b(?:final\s+|abstract\s+)?(?:class|trait|interface)\s+(\w+)[^{]*\{', source):
        start = cls.end(); depth = 1; i = start
        while i < len(source) and depth:
            depth += {'{': 1, '}': -1}.get(source[i], 0); i += 1
        names = re.findall(r'\n\s+(?:(?:public|private|protected|static|final|abstract)\s+)*function\s+(\w+)\s*\(', source[start:i])
        dup = sorted({n for n in names if names.count(n) > 1})
        for d in dup:
            print(f'PHP duplicate method {cls.group(1)}::{d}(): {path}')
            if path not in bad: bad.append(path)
    for problem in test_helper_collisions(path):
        print('PHP test helper collision:', problem, '-', path)
        if path not in bad: bad.append(path)

for b in bad:
    print('PHP syntax error:', b)
print(f'checked {len(files)} PHP files; errors: {len(bad)}')
sys.exit(1 if bad else 0)
