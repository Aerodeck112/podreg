<?php

namespace App\Domain\Import\Crm;

/**
 * Citește un dump MySQL (mysqldump / phpMyAdmin) fără server MySQL: parsează CREATE TABLE (ordinea coloanelor)
 * și instrucțiunile INSERT (cu sau fără listă de coloane, multi-rând, șiruri cu \' '' \\ \n, NULL, numere, hex).
 */
class SqlDumpParser
{
    /** @var array<string,string[]> tabel => coloane */
    private array $columns = [];

    /** @var array<string,array<int,array<string,mixed>>> */
    private array $rows = [];

    public static function fromFile(string $path, ?string $schemaFallback = null): self
    {
        if (! is_file($path)) {
            throw new \InvalidArgumentException("Fișierul dump nu există: $path");
        }
        $parser = new self;
        if ($schemaFallback && is_file($schemaFallback)) {
            $parser->parse((string) file_get_contents($schemaFallback), true);
        }
        $parser->parse((string) file_get_contents($path));

        return $parser;
    }

    public function parse(string $sql, bool $schemaOnly = false): void
    {
        $len = strlen($sql);
        $pos = 0;
        while ($pos < $len) {
            // sărim spații și comentarii
            if (preg_match('/\G(?:\s+|--[^\n]*\n?|#[^\n]*\n?|\/\*.*?\*\/;?)/s', $sql, $m, 0, $pos) && $m[0] !== '') {
                $pos += strlen($m[0]);

                continue;
            }
            if (preg_match('/\GCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?\s*\(/i', $sql, $m, 0, $pos)) {
                $end = $this->statementEnd($sql, $pos + strlen($m[0]));
                $this->columns[strtolower($m[1])] = $this->columnsFromCreate(substr($sql, $pos + strlen($m[0]), $end - $pos - strlen($m[0])));
                $pos = $end + 1;

                continue;
            }
            if (! $schemaOnly && preg_match('/\G(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+`?(\w+)`?\s*(\(([^)]*)\))?\s*VALUES\s*/i', $sql, $m, 0, $pos)) {
                $table = strtolower($m[1]);
                $cols = isset($m[3]) && trim($m[3]) !== '' ? array_map(fn ($c) => trim($c, " `\t\n\r"), explode(',', $m[3])) : ($this->columns[$table] ?? null);
                $pos += strlen($m[0]);
                $pos = $this->readValues($sql, $pos, $table, $cols);

                continue;
            }
            // altă instrucțiune: sărim până la ; (în afara șirurilor)
            $pos = $this->statementEnd($sql, $pos) + 1;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function rows(string $table): array
    {
        return $this->rows[strtolower($table)] ?? [];
    }

    /** @return string[] */
    public function tables(): array
    {
        return array_keys($this->rows);
    }

    public function hasTable(string $table): bool
    {
        return isset($this->columns[strtolower($table)]) || isset($this->rows[strtolower($table)]);
    }

    private function readValues(string $sql, int $pos, string $table, ?array $cols): int
    {
        $len = strlen($sql);
        while ($pos < $len) {
            while ($pos < $len && ctype_space($sql[$pos])) {
                $pos++;
            }
            if ($pos >= $len || $sql[$pos] !== '(') {
                break;
            }
            $pos++;
            $values = [];
            while ($pos < $len) {
                while ($pos < $len && ctype_space($sql[$pos])) {
                    $pos++;
                }
                $ch = $sql[$pos];
                if ($ch === "'" || $ch === '"') {
                    [$value, $pos] = $this->readString($sql, $pos, $ch);
                    $values[] = $value;
                } else {
                    $start = $pos;
                    $depth = 0;
                    while ($pos < $len && ! (($sql[$pos] === ',' || $sql[$pos] === ')') && $depth === 0)) {
                        if ($sql[$pos] === '(') {
                            $depth++;
                        } elseif ($sql[$pos] === ')') {
                            $depth--;
                        }
                        $pos++;
                    }
                    $token = trim(substr($sql, $start, $pos - $start));
                    $values[] = match (true) {
                        strcasecmp($token, 'NULL') === 0 => null,
                        (bool) preg_match('/^0x([0-9a-f]+)$/i', $token, $h) => (string) hex2bin(strlen($h[1]) % 2 ? '0'.$h[1] : $h[1]),
                        (bool) preg_match('/^_\w+\s*\'/', $token) => trim(preg_replace('/^_\w+\s*/', '', $token), "'"),
                        default => $token, // numerele rămân șiruri: fără pierdere de precizie
                    };
                }
                while ($pos < $len && ctype_space($sql[$pos])) {
                    $pos++;
                }
                if ($sql[$pos] === ',') {
                    $pos++;

                    continue;
                }
                if ($sql[$pos] === ')') {
                    $pos++;
                    break;
                }
            }
            if ($cols === null) {
                throw new \RuntimeException("Dump fără listă de coloane pentru tabelul `$table` și fără CREATE TABLE — dați și fișierul de schemă (--schema).");
            }
            if (count($cols) !== count($values)) {
                throw new \RuntimeException("Tabelul `$table`: ".count($values).' valori pentru '.count($cols).' coloane.');
            }
            $this->rows[$table][] = array_combine($cols, $values);
            while ($pos < $len && ctype_space($sql[$pos])) {
                $pos++;
            }
            if ($pos < $len && $sql[$pos] === ',') {
                $pos++;

                continue;
            }
            break;
        }

        // restul instrucțiunii (ex. ON DUPLICATE KEY ...) până la ;
        return $this->statementEnd($sql, $pos) + 1;
    }

    /** @return array{0:string,1:int} */
    private function readString(string $sql, int $pos, string $quote): array
    {
        $len = strlen($sql);
        $pos++;
        $out = '';
        while ($pos < $len) {
            $ch = $sql[$pos];
            if ($ch === '\\' && $pos + 1 < $len) {
                $next = $sql[$pos + 1];
                $out .= match ($next) {
                    'n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0", 'Z' => "\x1A", 'b' => "\x08",
                    default => $next,
                };
                $pos += 2;

                continue;
            }
            if ($ch === $quote) {
                if ($pos + 1 < $len && $sql[$pos + 1] === $quote) {
                    $out .= $quote;
                    $pos += 2;

                    continue;
                }

                return [$out, $pos + 1];
            }
            $out .= $ch;
            $pos++;
        }

        return [$out, $pos];
    }

    /** Poziția lui ; care încheie instrucțiunea (ignorând șirurile). */
    private function statementEnd(string $sql, int $pos): int
    {
        $len = strlen($sql);
        while ($pos < $len) {
            $ch = $sql[$pos];
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                if ($ch === '`') {
                    $pos = strpos($sql, '`', $pos + 1);
                    $pos = $pos === false ? $len : $pos + 1;
                } else {
                    [, $pos] = $this->readString($sql, $pos, $ch);
                }

                continue;
            }
            if ($ch === ';') {
                return $pos;
            }
            $pos++;
        }

        return $len;
    }

    /** @return string[] */
    private function columnsFromCreate(string $body): array
    {
        $cols = [];
        $depth = 0;
        $current = '';
        $parts = [];
        foreach (str_split($body) as $ch) {
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth < 0) {
                    break;
                }
            }
            if ($ch === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';

                continue;
            }
            $current .= $ch;
        }
        $parts[] = $current;
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '' || preg_match('/^(PRIMARY|UNIQUE|KEY|INDEX|CONSTRAINT|FOREIGN|FULLTEXT|CHECK)\b/i', $part)) {
                continue;
            }
            if (preg_match('/^`?(\w+)`?\s+/', $part, $m)) {
                $cols[] = $m[1];
            }
        }

        return $cols;
    }
}
