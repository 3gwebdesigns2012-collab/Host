#!/usr/bin/env python3
"""Flags test helpers that shadow a public/final method of the Laravel or PHPUnit test case.

Such a helper is a fatal error at include time ("Access level ... must be public" / "Cannot override final method"):
PHPUnit dies before a single test runs and the CI log does not name the file clearly. Pure regex, no dependencies,
so it runs in CI before PHPUnit.
"""
import glob, re, sys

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

bad = 0
for path in sorted(glob.glob('tests/**/*.php', recursive=True)):
    for problem in test_helper_collisions(path):
        print(f'::error title=PHP test helper collision::{path}: {problem}')
        bad += 1
print(f'checked test helpers; collisions: {bad}')
sys.exit(1 if bad else 0)
