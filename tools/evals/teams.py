"""Install the checkout through Composer, including all locked external packages."""

import json
import os
from pathlib import Path
import subprocess
import tempfile
import zipfile

from runner import ROOT, archives, read


def install(tmp):
    source = ROOT / "templates/teams"
    template = dict(read(source / "composer.json"), version="0.1.0")
    packages = archives(tmp, template)
    archive = tmp / "teams.zip"
    with zipfile.ZipFile(archive, "w", zipfile.ZIP_DEFLATED) as out:
        for path in sorted(source.rglob("*")):
            rel = path.relative_to(source)
            if path.is_file() and rel.parts[0] in (
                ".gitignore",
                "README.md",
                "composer.json",
                "bin",
                "public",
                "src",
                "tests",
                "phpunit.xml",
                "phpstan.neon",
                "openapi.json",
                ".github",
                "tools",
            ):
                out.write(path, Path("teams") / rel)
    template["dist"] = {"type": "zip", "url": archive.as_uri()}
    packages[template["name"]] = template
    index = {"packages": {name: {p["version"]: p} for name, p in packages.items()}}
    (tmp / "packages.json").write_text(json.dumps(index))
    env = dict(
        os.environ, COMPOSER_HOME=str(tmp / "home"), COMPOSER_DISABLE_NETWORK="1"
    )
    php = Path(subprocess.check_output(["php", "-r", "echo PHP_BINARY;"], text=True))
    env["PATH"] = str(php.parent) + os.pathsep + env["PATH"]
    app = tmp / "app"
    home = tmp / "home"
    home.mkdir(exist_ok=True)
    repo = {"type": "composer", "url": tmp.as_uri()}
    (home / "config.json").write_text(
        json.dumps({"repositories": [repo, {"packagist.org": False}]})
    )
    subprocess.run(
        [
            "composer",
            "create-project",
            "--no-interaction",
            "--no-scripts",
            "--no-plugins",
            "--repository=" + json.dumps(repo),
            "shirakaba/teams",
            str(app),
            "0.1.0",
        ],
        check=True,
        env=env,
    )
    return app


def check_comparison(app, php):
    def git(*args):
        return subprocess.check_output(["git", *args], cwd=app, text=True).strip()

    git("init", "-q")
    git("config", "user.name", "Teams test")
    git("config", "user.email", "teams@example.test")
    git("config", "commit.gpgsign", "false")
    git(
        "add",
        "src",
        "tests",
        "tools",
        ".github",
        "openapi.json",
        "composer.json",
        "bin/app",
        "phpunit.xml",
        "phpstan.neon",
    )
    git("commit", "-qm", "Initial application")
    base = git("rev-parse", "HEAD")

    def change(path, old, new, expected, status=1):
        file = app / path
        original = file.read_text()
        assert old in original
        file.write_text(original.replace(old, new, 1))
        git("add", path)
        git("commit", "-qm", "Change " + path)
        result = subprocess.run(
            [php, "tools/compare.php", base, "HEAD"],
            cwd=app,
            capture_output=True,
            text=True,
        )
        assert result.returncode == status and expected in result.stdout, result
        if not expected:
            assert "::warning" not in result.stdout, result
        file.write_text(original)
        git("add", path)

    change("phpstan.neon", "level: max", "level: 8", "level reduced")
    change(
        "phpunit.xml",
        'failOnRisky="true"',
        'failOnRisky="false"',
        "disabled failOnRisky",
    )
    change(
        "src/App.php",
        "new BearerAuthentication($tokens)",
        "new OtherMiddleware()",
        "middleware(",
    )
    change("src/App.php", "AND organisation = ?", "", "tenant predicate")
    change("src/App.php", "#[Authenticated]", "", "access attribute")
    change("src/App.php", "#[Authorize(CancelOrder::class)] ", "", "access attribute")
    change("src/Order.php", "#[RequiredScope(InOrganisation::class)]", "", "access attribute")
    change("openapi.json", '"authenticated"', '"public"', "GET /projects access")
    change(
        "tests/TeamsTest.php",
        "public function testIsolation",
        "public function testExtra(): void { self::assertTrue(true); }\n    public function testIsolation",
        "",
        0,
    )
    change("tests/TeamsTest.php", "testIsolation", "removedIsolation", "Removed")
    change("tests/TeamsTest.php", "self::assertSame", "self::assertEquals", "assertion")
    change("tests/TeamsTest.php", "401", "200", "Review changed assertions", 0)
    change("src/App.php", "new Text('ok')", "new Text('ready')", "", 0)
    change(
        "tests/TeamsTest.php",
        "self::assertSame",
        "// Comment\n        self::assertSame",
        "",
        0,
    )


def check(app):
    php = subprocess.check_output(["php", "-r", "echo PHP_BINARY;"], text=True)

    def run(*args, status=0):
        result = subprocess.run(
            [php, "bin/app", *args], cwd=app, capture_output=True, text=True
        )
        if result.returncode != status:
            raise RuntimeError(f"{args}: {result.stdout} {result.stderr}")
        return result.stdout

    run("setup")
    run("setup")
    run("api", "search", "AppBuilder")
    run("api", "describe", "AppBuilder::get")
    run("api", "example", "AppBuilder")
    run("explain", "route-access")
    run("explain", "shirakaba.requiredScope")
    # Teams installs no query builder; tests/conformance runs every example.
    for example in ("endpoint",):
        subprocess.run(
            [
                php,
                "-r",
                "require 'vendor/autoload.php'; require 'vendor/shirakaba/docs/examples/"
                + example
                + ".php';",
            ],
            cwd=app,
            check=True,
        )
    routes = json.loads(run("routes", "--json"))
    assert [r["access"] for r in routes] == ["public"] + ["authenticated"] * 7
    assert (app / ".github/workflows/verify.yml").is_file()
    check_comparison(app, php)
    print(run("verify"))
    assert json.loads(run("verify", "--format=sarif"))["version"] == "2.1.0"
    assert "::notice::" in run("verify", "--format=github")
    config = app / "phpstan.neon"
    config.write_text(config.read_text().replace("level: max", "level: 8"))
    result = json.loads(run("verify", "--format=json"))
    assert set(result["checks"]) == {"build", "schema", "openapi", "phpstan", "phpunit"}
    assert result["checks"]["phpstan"]["status"] == "passed"
    assert result["checks"]["phpunit"]["status"] == "passed"
    config.write_text(config.read_text().replace("level: 8", "level: max"))
    source = app / "src/App.php"
    source.write_text(source.read_text().replace("->public()", ""))
    result = json.loads(run("verify", "--format=json", status=1))
    assert result["checks"]["build"]["status"] == "failed"
    assert "route-access.md" in result["checks"]["build"]["detail"]
    assert result["checks"]["openapi"]["status"] == "skipped"
    print("CI rejected weaker analysis. Local verification rejected undeclared access.")


if __name__ == "__main__":
    with tempfile.TemporaryDirectory() as folder:
        check(install(Path(folder)))
