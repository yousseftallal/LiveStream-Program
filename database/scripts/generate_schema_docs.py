"""Generate the data dictionary and full Mermaid ERD from mysql.sql.

Run from the project root: python database/scripts/generate_schema_docs.py
The SQL file remains the source of truth; generated docs are checked in for review.
"""

from __future__ import annotations

import re
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]
SQL_PATH = ROOT / "database" / "schema" / "mysql.sql"
DOCS_DIR = ROOT / "docs" / "database"


def table_blocks(sql: str) -> list[tuple[str, str]]:
    blocks: list[tuple[str, str]] = []
    for match in re.finditer(r"CREATE TABLE\s+([A-Za-z0-9_]+)\s*\(", sql):
        name = match.group(1)
        opening = match.end() - 1
        depth = 1
        quote: str | None = None
        i = opening + 1
        while i < len(sql) and depth:
            char = sql[i]
            if quote:
                if char == quote and (i == 0 or sql[i - 1] != "\\"):
                    quote = None
            elif char in ("'", '"', '`'):
                quote = char
            elif char == "(":
                depth += 1
            elif char == ")":
                depth -= 1
            i += 1
        if depth:
            raise ValueError(f"Unclosed CREATE TABLE body: {name}")
        blocks.append((name, sql[opening + 1 : i - 1]))
    return blocks


def top_level_items(body: str) -> list[str]:
    items: list[str] = []
    depth = 0
    quote: str | None = None
    start = 0
    for i, char in enumerate(body):
        if quote:
            if char == quote and (i == 0 or body[i - 1] != "\\"):
                quote = None
        elif char in ("'", '"', '`'):
            quote = char
        elif char == "(":
            depth += 1
        elif char == ")":
            depth -= 1
        elif char == "," and depth == 0:
            items.append(body[start:i].strip())
            start = i + 1
    tail = body[start:].strip()
    if tail:
        items.append(tail)
    return items


def parse_table(name: str, body: str) -> dict:
    columns: list[tuple[str, str]] = []
    keys: list[str] = []
    primary: set[str] = set()
    unique: set[str] = set()
    foreign: list[tuple[str, list[str], str, list[str], str]] = []
    for item in top_level_items(body):
        if re.match(r"^(PRIMARY|UNIQUE|KEY|CONSTRAINT)\b", item, re.I):
            keys.append(item)
            pk = re.search(r"PRIMARY KEY\s*\(([^)]+)\)", item, re.I)
            if pk:
                primary.update(part.strip().strip('`') for part in pk.group(1).split(','))
            uq = re.search(r"UNIQUE(?: KEY)?\s+\w+\s*\(([^)]+)\)", item, re.I)
            if uq:
                unique_columns = [part.strip().strip('`') for part in uq.group(1).split(',')]
                if len(unique_columns) == 1:
                    unique.add(unique_columns[0])
            fk = re.search(
                r"CONSTRAINT\s+(\w+)\s+FOREIGN KEY\s*\(([^)]+)\)\s+REFERENCES\s+(\w+)\s*\(([^)]+)\)",
                item,
                re.I,
            )
            if fk:
                cols = [part.strip().strip('`') for part in fk.group(2).split(',')]
                refs = [part.strip().strip('`') for part in fk.group(4).split(',')]
                foreign.append((fk.group(1), cols, fk.group(3), refs, item))
        else:
            col = re.match(r"`?(\w+)`?\s+(.+)$", item, re.S)
            if col:
                columns.append((col.group(1), re.sub(r"\s+", " ", col.group(2)).strip()))
    return {"name": name, "columns": columns, "keys": keys, "primary": primary, "unique": unique, "foreign": foreign}


def mermaid_type(definition: str) -> str:
    base = definition.split()[0]
    base = re.sub(r"[^A-Za-z0-9]+", "_", base).strip("_").lower()
    return base or "value"


def write_data_dictionary(tables: list[dict]) -> None:
    out = [
        "# MySQL data dictionary",
        "",
        "Generated from [`database/schema/mysql.sql`](../../database/schema/mysql.sql). Column names, types, nullability, defaults, foreign keys, unique constraints, checks and indexes in that DDL are canonical. Rebuild this file with `python database/scripts/generate_schema_docs.py`.",
        "",
        f"**Table count:** {len(tables)}  ",
        f"**Foreign key count:** {sum(len(t['foreign']) for t in tables)}",
        "",
    ]
    for table in tables:
        out += [f"## `{table['name']}`", "", "### Columns", "", "| Column | Definition |", "|---|---|"]
        for column, definition in table["columns"]:
            safe_definition = definition.replace("|", "\\|")
            out.append(f"| `{column}` | `{safe_definition}` |")
        out += ["", "### Keys, indexes, and constraints", ""]
        if table["keys"]:
            for key in table["keys"]:
                normalized_key = re.sub(r"\s+", " ", key)
                out.append(f"- `{normalized_key}`")
        else:
            out.append("- None declared.")
        out.append("")
    (DOCS_DIR / "data-dictionary.md").write_text("\n".join(out), encoding="utf-8")


def write_erd(tables: list[dict]) -> None:
    out = [
        "# Entity relationship diagram",
        "",
        "Generated from the foreign-key definitions in the canonical MySQL DDL. All entities and declared columns are included; indexes and check constraints are in [data-dictionary.md](data-dictionary.md).",
        "",
        "```mermaid",
        "erDiagram",
    ]
    for table in tables:
        out.append(f"  {table['name']} {{")
        for column, definition in table["columns"]:
            marks: list[str] = []
            if column in table["primary"]:
                marks.append("PK")
            if any(column in fk[1] for fk in table["foreign"]):
                marks.append("FK")
            if column in table["unique"]:
                marks.append("UK")
            suffix = " " + " ".join(marks) if marks else ""
            out.append(f"    {mermaid_type(definition)} {column}{suffix}")
        out.append("  }")
    for table in tables:
        for constraint, columns, parent, ref_columns, original in table["foreign"]:
            child_unique = any(
                re.search(r"(?:PRIMARY KEY|UNIQUE(?: KEY)?\s+\w+)\s*\(([^)]+)\)", key, re.I)
                and [p.strip().strip('`') for p in re.search(r"\(([^)]+)\)", key).group(1).split(',')] == columns
                for key in table["keys"]
            )
            cardinality = "||--o|" if child_unique else "||--o{"
            label = constraint.removeprefix("fk_").replace("_", " ")
            out.append(f"  {parent} {cardinality} {table['name']} : \"{label}\"")
    out += ["```", ""]
    (DOCS_DIR / "ERD.md").write_text("\n".join(out), encoding="utf-8")


def main() -> None:
    sql = SQL_PATH.read_text(encoding="utf-8")
    tables = [parse_table(name, body) for name, body in table_blocks(sql)]
    if len({table["name"] for table in tables}) != len(tables):
        raise SystemExit("Duplicate table name found in mysql.sql")
    write_data_dictionary(tables)
    write_erd(tables)
    print(f"Generated docs for {len(tables)} tables and {sum(len(t['foreign']) for t in tables)} foreign keys.")


if __name__ == "__main__":
    main()
