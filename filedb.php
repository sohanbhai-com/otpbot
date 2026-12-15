<?php
/**
 * filedb.php - File based database (MySQL / PDO replacement)
 *
 * Every table is stored as one file inside the /data folder:
 *     data/users.json.php, data/orders.json.php, ...
 *
 * The class exposes the same methods the project already used on PDO
 * (prepare / query / exec / execute / fetch / fetchAll / fetchColumn /
 * rowCount / lastInsertId), so the existing pages keep working unchanged.
 *
 * Each data file starts with a PHP guard line, so even if a web server
 * ignores .htaccess the contents can never be downloaded.
 *
 * Supported SQL: SELECT (JOIN, WHERE, GROUP BY, HAVING, ORDER BY, LIMIT,
 * COUNT/SUM/AVG/MIN/MAX/COALESCE/CASE/FIELD ...), INSERT, UPDATE, DELETE.
 * CREATE / ALTER statements are accepted and ignored (schema lives below).
 */

// If the PDO extension is missing, provide the constants the pages use.
if (!class_exists('PDO', false)) {
    class PDO {
        const FETCH_ASSOC = 2;
        const FETCH_NUM = 3;
        const FETCH_BOTH = 4;
        const FETCH_COLUMN = 7;
        const ATTR_ERRMODE = 3;
        const ERRMODE_EXCEPTION = 2;
        const ATTR_DEFAULT_FETCH_MODE = 19;
        const ATTR_EMULATE_PREPARES = 20;
    }
}

class FileDBException extends Exception {}

/* ====================================================================
 *  SQL PARSER  ->  AST
 * ==================================================================== */
class FileDBParser
{
    private $sql;
    private $tok = [];
    private $pos = 0;
    private $paramCount = 0;

    private static $reserved = [
        'FROM', 'WHERE', 'LEFT', 'RIGHT', 'INNER', 'OUTER', 'JOIN', 'ON', 'GROUP', 'ORDER',
        'HAVING', 'LIMIT', 'OFFSET', 'SET', 'VALUES', 'AND', 'OR', 'AS', 'UNION', 'BY'
    ];

    public function __construct($sql)
    {
        $this->sql = $sql;
    }

    public function parse()
    {
        $sql = trim($this->sql);
        if (preg_match('/^\s*(CREATE|ALTER|SET|START|COMMIT|BEGIN|ROLLBACK)\b/i', $sql)) {
            return ['type' => 'ddl'];
        }
        $this->tok = $this->tokenize($sql);
        $this->pos = 0;
        $this->paramCount = 0;

        $first = strtoupper($this->peekValue());
        switch ($first) {
            case 'SELECT': $ast = $this->parseSelect(); break;
            case 'INSERT': $ast = $this->parseInsert(); break;
            case 'UPDATE': $ast = $this->parseUpdate(); break;
            case 'DELETE': $ast = $this->parseDelete(); break;
            default:
                throw new FileDBException("Unsupported SQL statement: " . substr($sql, 0, 60));
        }
        $this->acceptOp(';');
        if ($this->pos < count($this->tok)) {
            throw new FileDBException("Unexpected token '" . $this->tok[$this->pos]['v'] . "' in SQL");
        }
        return $ast;
    }

    /* ---------------- tokenizer ---------------- */
    private function tokenize($sql)
    {
        $t = [];
        $len = strlen($sql);
        $i = 0;
        while ($i < $len) {
            $c = $sql[$i];
            if (ctype_space($c)) { $i++; continue; }

            if ($c === '-' && substr($sql, $i, 2) === '--') {
                while ($i < $len && $sql[$i] !== "\n") $i++;
                continue;
            }
            if ($c === '#') {
                while ($i < $len && $sql[$i] !== "\n") $i++;
                continue;
            }

            $start = $i;

            if ($c === "'" || $c === '"') {
                $q = $c;
                $i++;
                $val = '';
                while ($i < $len) {
                    $ch = $sql[$i];
                    if ($ch === '\\' && $i + 1 < $len) {
                        $n = $sql[$i + 1];
                        $map = ['n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0"];
                        $val .= isset($map[$n]) ? $map[$n] : $n;
                        $i += 2;
                        continue;
                    }
                    if ($ch === $q) {
                        if ($i + 1 < $len && $sql[$i + 1] === $q) { $val .= $q; $i += 2; continue; }
                        break;
                    }
                    $val .= $ch;
                    $i++;
                }
                $i++; // closing quote
                $t[] = ['t' => 'str', 'v' => $val, 's' => $start, 'e' => $i];
                continue;
            }

            if ($c === '`') {
                $i++;
                $val = '';
                while ($i < $len && $sql[$i] !== '`') { $val .= $sql[$i]; $i++; }
                $i++;
                $t[] = ['t' => 'id', 'v' => $val, 's' => $start, 'e' => $i];
                continue;
            }

            if (ctype_digit($c) || ($c === '.' && $i + 1 < $len && ctype_digit($sql[$i + 1]))) {
                if (preg_match('/\G(?:\d+\.\d*|\.\d+|\d+)/', $sql, $m, 0, $i)) {
                    $txt = $m[0];
                    $i += strlen($txt);
                    $val = (strpos($txt, '.') !== false) ? (float)$txt : (int)$txt;
                    $t[] = ['t' => 'num', 'v' => $val, 's' => $start, 'e' => $i];
                    continue;
                }
            }

            if (ctype_alpha($c) || $c === '_') {
                while ($i < $len && (ctype_alnum($sql[$i]) || $sql[$i] === '_' || $sql[$i] === '$')) $i++;
                $t[] = ['t' => 'w', 'v' => substr($sql, $start, $i - $start), 's' => $start, 'e' => $i];
                continue;
            }

            if ($c === '?') {
                $i++;
                $t[] = ['t' => 'q', 'v' => '?', 's' => $start, 'e' => $i];
                continue;
            }

            $two = substr($sql, $i, 2);
            if (in_array($two, ['<=', '>=', '<>', '!='], true)) {
                $i += 2;
                $t[] = ['t' => 'op', 'v' => $two, 's' => $start, 'e' => $i];
                continue;
            }
            if (strpos('=<>+-*/%(),.;', $c) !== false) {
                $i++;
                $t[] = ['t' => 'op', 'v' => $c, 's' => $start, 'e' => $i];
                continue;
            }

            throw new FileDBException("Unexpected character '$c' in SQL");
        }
        return $t;
    }

    /* ---------------- token helpers ---------------- */
    private function peek($o = 0)
    {
        return isset($this->tok[$this->pos + $o]) ? $this->tok[$this->pos + $o] : null;
    }

    private function peekValue()
    {
        $t = $this->peek();
        return $t ? (string)$t['v'] : '';
    }

    private function isKw($kw, $o = 0)
    {
        $t = $this->peek($o);
        return $t && $t['t'] === 'w' && strtoupper($t['v']) === $kw;
    }

    private function acceptKw($kw)
    {
        if ($this->isKw($kw)) { $this->pos++; return true; }
        return false;
    }

    private function expectKw($kw)
    {
        if (!$this->acceptKw($kw)) {
            throw new FileDBException("SQL syntax error: expected $kw near '" . $this->peekValue() . "'");
        }
    }

    private function isOp($op, $o = 0)
    {
        $t = $this->peek($o);
        return $t && $t['t'] === 'op' && $t['v'] === $op;
    }

    private function acceptOp($op)
    {
        if ($this->isOp($op)) { $this->pos++; return true; }
        return false;
    }

    private function expectOp($op)
    {
        if (!$this->acceptOp($op)) {
            throw new FileDBException("SQL syntax error: expected '$op' near '" . $this->peekValue() . "'");
        }
    }

    private function name()
    {
        $t = $this->peek();
        if ($t && ($t['t'] === 'w' || $t['t'] === 'id')) {
            $this->pos++;
            return $t['v'];
        }
        throw new FileDBException("SQL syntax error: expected a name near '" . $this->peekValue() . "'");
    }

    /* ---------------- statements ---------------- */
    private function parseTableRef()
    {
        $table = $this->name();
        $alias = $table;
        if ($this->acceptKw('AS')) {
            $alias = $this->name();
        } else {
            $t = $this->peek();
            if ($t && ($t['t'] === 'id' || ($t['t'] === 'w' && !in_array(strtoupper($t['v']), self::$reserved, true)))) {
                $alias = $this->name();
            }
        }
        return ['table' => $table, 'alias' => $alias];
    }

    private function parseSelect()
    {
        $this->expectKw('SELECT');
        $this->acceptKw('DISTINCT');
        $ast = ['type' => 'select', 'items' => [], 'joins' => [], 'where' => null,
                'group' => [], 'having' => null, 'order' => [], 'limit' => null, 'offset' => null];

        do {
            $ast['items'][] = $this->parseSelectItem();
        } while ($this->acceptOp(','));

        $this->expectKw('FROM');
        $ast['from'] = $this->parseTableRef();

        while (true) {
            $type = null;
            if ($this->acceptKw('LEFT')) { $this->acceptKw('OUTER'); $this->expectKw('JOIN'); $type = 'left'; }
            elseif ($this->acceptKw('INNER')) { $this->expectKw('JOIN'); $type = 'inner'; }
            elseif ($this->acceptKw('JOIN')) { $type = 'inner'; }
            else break;
            $ref = $this->parseTableRef();
            $this->expectKw('ON');
            $ref['on'] = $this->parseExpr();
            $ref['jtype'] = $type;
            $ast['joins'][] = $ref;
        }

        if ($this->acceptKw('WHERE')) $ast['where'] = $this->parseExpr();

        if ($this->acceptKw('GROUP')) {
            $this->expectKw('BY');
            do { $ast['group'][] = $this->parseExpr(); } while ($this->acceptOp(','));
        }
        if ($this->acceptKw('HAVING')) $ast['having'] = $this->parseExpr();

        if ($this->acceptKw('ORDER')) {
            $this->expectKw('BY');
            do {
                $e = $this->parseExpr();
                $dir = 'ASC';
                if ($this->acceptKw('DESC')) $dir = 'DESC';
                else $this->acceptKw('ASC');
                $ast['order'][] = ['e' => $e, 'dir' => $dir];
            } while ($this->acceptOp(','));
        }

        if ($this->acceptKw('LIMIT')) {
            $first = $this->parsePrimary();
            if ($this->acceptOp(',')) {
                $ast['offset'] = $first;
                $ast['limit'] = $this->parsePrimary();
            } else {
                $ast['limit'] = $first;
                if ($this->acceptKw('OFFSET')) $ast['offset'] = $this->parsePrimary();
            }
        }
        return $ast;
    }

    private function parseSelectItem()
    {
        if ($this->isOp('*')) {
            $this->pos++;
            return ['star' => true, 't' => null];
        }
        $t0 = $this->peek();
        if ($t0 && ($t0['t'] === 'w' || $t0['t'] === 'id') && $this->isOp('.', 1) && $this->isOp('*', 2)) {
            $this->pos += 3;
            return ['star' => true, 't' => $t0['v']];
        }

        $start = $t0 ? $t0['s'] : 0;
        $expr = $this->parseExpr();
        $endTok = $this->tok[$this->pos - 1];
        $text = trim(substr($this->sql, $start, $endTok['e'] - $start));

        $alias = null;
        if ($this->acceptKw('AS')) {
            $alias = $this->name();
        } else {
            $t = $this->peek();
            if ($t && ($t['t'] === 'id' || ($t['t'] === 'w' && !in_array(strtoupper($t['v']), self::$reserved, true)))) {
                $alias = $this->name();
            }
        }
        if ($alias === null) {
            $alias = ($expr['k'] === 'col') ? $expr['n'] : $text;
        }
        return ['star' => false, 'e' => $expr, 'name' => $alias];
    }

    private function parseInsert()
    {
        $this->expectKw('INSERT');
        $this->expectKw('INTO');
        $table = $this->name();
        $this->expectOp('(');
        $cols = [];
        do { $cols[] = $this->name(); } while ($this->acceptOp(','));
        $this->expectOp(')');
        $this->expectKw('VALUES');
        $this->expectOp('(');
        $vals = [];
        do { $vals[] = $this->parseExpr(); } while ($this->acceptOp(','));
        $this->expectOp(')');
        if (count($cols) !== count($vals)) {
            throw new FileDBException("Column count doesn't match value count");
        }
        return ['type' => 'insert', 'table' => $table, 'cols' => $cols, 'vals' => $vals];
    }

    private function parseUpdate()
    {
        $this->expectKw('UPDATE');
        $table = $this->name();
        $this->expectKw('SET');
        $set = [];
        do {
            $col = $this->name();
            if ($this->acceptOp('.')) $col = $this->name();
            $this->expectOp('=');
            $set[] = [$col, $this->parseExpr()];
        } while ($this->acceptOp(','));
        $where = null;
        if ($this->acceptKw('WHERE')) $where = $this->parseExpr();
        return ['type' => 'update', 'table' => $table, 'set' => $set, 'where' => $where];
    }

    private function parseDelete()
    {
        $this->expectKw('DELETE');
        $this->expectKw('FROM');
        $table = $this->name();
        $where = null;
        if ($this->acceptKw('WHERE')) $where = $this->parseExpr();
        return ['type' => 'delete', 'table' => $table, 'where' => $where];
    }

    /* ---------------- expressions ---------------- */
    private function parseExpr() { return $this->parseOr(); }

    private function parseOr()
    {
        $l = $this->parseAnd();
        while ($this->acceptKw('OR')) {
            $l = ['k' => 'or', 'l' => $l, 'r' => $this->parseAnd()];
        }
        return $l;
    }

    private function parseAnd()
    {
        $l = $this->parseNot();
        while ($this->acceptKw('AND')) {
            $l = ['k' => 'and', 'l' => $l, 'r' => $this->parseNot()];
        }
        return $l;
    }

    private function parseNot()
    {
        if ($this->acceptKw('NOT')) {
            return ['k' => 'not', 'e' => $this->parseNot()];
        }
        return $this->parseCmp();
    }

    private function parseCmp()
    {
        $l = $this->parseAdd();
        while (true) {
            $t = $this->peek();
            if ($t && $t['t'] === 'op' && in_array($t['v'], ['=', '!=', '<>', '<', '>', '<=', '>='], true)) {
                $this->pos++;
                $l = ['k' => 'bin', 'op' => $t['v'], 'l' => $l, 'r' => $this->parseAdd()];
                continue;
            }
            if ($this->isKw('IS')) {
                $this->pos++;
                $neg = $this->acceptKw('NOT');
                $this->expectKw('NULL');
                $l = ['k' => 'isnull', 'e' => $l, 'neg' => $neg];
                continue;
            }
            $neg = false;
            if ($this->isKw('NOT') && ($this->isKw('IN', 1) || $this->isKw('LIKE', 1))) {
                $this->pos++;
                $neg = true;
            }
            if ($this->acceptKw('IN')) {
                $this->expectOp('(');
                $list = [];
                do { $list[] = $this->parseExpr(); } while ($this->acceptOp(','));
                $this->expectOp(')');
                $l = ['k' => 'in', 'e' => $l, 'list' => $list, 'neg' => $neg];
                continue;
            }
            if ($this->acceptKw('LIKE')) {
                $l = ['k' => 'like', 'e' => $l, 'p' => $this->parseAdd(), 'neg' => $neg];
                continue;
            }
            break;
        }
        return $l;
    }

    private function parseAdd()
    {
        $l = $this->parseMul();
        while ($this->isOp('+') || $this->isOp('-')) {
            $op = $this->tok[$this->pos]['v'];
            $this->pos++;
            $l = ['k' => 'arith', 'op' => $op, 'l' => $l, 'r' => $this->parseMul()];
        }
        return $l;
    }

    private function parseMul()
    {
        $l = $this->parseUnary();
        while ($this->isOp('*') || $this->isOp('/') || $this->isOp('%')) {
            $op = $this->tok[$this->pos]['v'];
            $this->pos++;
            $l = ['k' => 'arith', 'op' => $op, 'l' => $l, 'r' => $this->parseUnary()];
        }
        return $l;
    }

    private function parseUnary()
    {
        if ($this->acceptOp('-')) return ['k' => 'neg', 'e' => $this->parseUnary()];
        if ($this->acceptOp('+')) return $this->parseUnary();
        return $this->parsePrimary();
    }

    private function parsePrimary()
    {
        $t = $this->peek();
        if (!$t) throw new FileDBException("SQL syntax error: unexpected end of query");

        if ($t['t'] === 'op' && $t['v'] === '(') {
            $this->pos++;
            $e = $this->parseExpr();
            $this->expectOp(')');
            return $e;
        }
        if ($t['t'] === 'num' || $t['t'] === 'str') {
            $this->pos++;
            return ['k' => 'lit', 'v' => $t['v']];
        }
        if ($t['t'] === 'q') {
            $this->pos++;
            return ['k' => 'param', 'i' => $this->paramCount++];
        }
        if ($t['t'] === 'id') {
            $this->pos++;
            return $this->parseColumnRest($t['v']);
        }
        if ($t['t'] === 'w') {
            $up = strtoupper($t['v']);
            if ($up === 'NULL') { $this->pos++; return ['k' => 'lit', 'v' => null]; }
            if ($up === 'TRUE') { $this->pos++; return ['k' => 'lit', 'v' => 1]; }
            if ($up === 'FALSE') { $this->pos++; return ['k' => 'lit', 'v' => 0]; }
            if ($up === 'CASE') return $this->parseCase();
            if ($up === 'CURRENT_TIMESTAMP') { $this->pos++; return ['k' => 'fn', 'n' => 'NOW', 'args' => [], 'distinct' => false, 'star' => false]; }

            if ($this->isOp('(', 1)) {
                $this->pos += 2;
                $fn = ['k' => 'fn', 'n' => $up, 'args' => [], 'distinct' => false, 'star' => false];
                if ($this->acceptOp('*')) {
                    $fn['star'] = true;
                } elseif (!$this->isOp(')')) {
                    if ($this->acceptKw('DISTINCT')) $fn['distinct'] = true;
                    do { $fn['args'][] = $this->parseExpr(); } while ($this->acceptOp(','));
                }
                $this->expectOp(')');
                return $fn;
            }
            $this->pos++;
            return $this->parseColumnRest($t['v']);
        }
        throw new FileDBException("SQL syntax error near '" . $t['v'] . "'");
    }

    private function parseColumnRest($first)
    {
        if ($this->isOp('.') ) {
            $this->pos++;
            $col = $this->name();
            return ['k' => 'col', 't' => $first, 'n' => $col];
        }
        return ['k' => 'col', 't' => null, 'n' => $first];
    }

    private function parseCase()
    {
        $this->expectKw('CASE');
        $whens = [];
        $else = null;
        while ($this->acceptKw('WHEN')) {
            $cond = $this->parseExpr();
            $this->expectKw('THEN');
            $res = $this->parseExpr();
            $whens[] = [$cond, $res];
        }
        if ($this->acceptKw('ELSE')) $else = $this->parseExpr();
        $this->expectKw('END');
        return ['k' => 'case', 'whens' => $whens, 'else' => $else];
    }
}

/* ====================================================================
 *  STATEMENT
 * ==================================================================== */
class FileDBStatement
{
    private $db;
    private $ast;
    private $rows = [];
    private $count = 0;
    private $pos = 0;

    public function __construct($db, $ast)
    {
        $this->db = $db;
        $this->ast = $ast;
    }

    public function execute($params = null)
    {
        $p = is_array($params) ? array_values($params) : [];
        $r = $this->db->runAst($this->ast, $p);
        $this->rows = $r['rows'];
        $this->count = $r['count'];
        $this->pos = 0;
        return true;
    }

    public function fetch($mode = null)
    {
        if ($this->pos >= count($this->rows)) return false;
        $row = $this->rows[$this->pos++];
        if ($mode === PDO::FETCH_NUM) return array_values($row);
        return $row;
    }

    public function fetchAll($mode = null, $arg = 0)
    {
        $out = [];
        $n = count($this->rows);
        while ($this->pos < $n) {
            $row = $this->rows[$this->pos++];
            if ($mode === PDO::FETCH_COLUMN) {
                $vals = array_values($row);
                $out[] = isset($vals[$arg]) ? $vals[$arg] : null;
            } elseif ($mode === PDO::FETCH_NUM) {
                $out[] = array_values($row);
            } else {
                $out[] = $row;
            }
        }
        return $out;
    }

    public function fetchColumn($col = 0)
    {
        if ($this->pos >= count($this->rows)) return false;
        $vals = array_values($this->rows[$this->pos++]);
        return array_key_exists($col, $vals) ? $vals[$col] : false;
    }

    public function rowCount() { return $this->count; }
    public function columnCount() { return $this->rows ? count($this->rows[0]) : 0; }
    public function closeCursor() { $this->pos = count($this->rows); return true; }
    public function setFetchMode($mode) { return true; }
}

/* ====================================================================
 *  DATABASE
 * ==================================================================== */
class FileDB
{
    const GUARD = "<?php http_response_code(403); exit; ?>\n";

    /** Table definitions: column => [type, default]. Types: int, d2, d4, str */
    public static $schema = [
        'settings' => [
            'unique' => [],
            'cols' => [
                'id' => ['int', 1], 'bot_token' => ['str', ''], 'bot_username' => ['str', ''],
                'smm_api_url' => ['str', 'https://smm-provider.com/api/v2'], 'smm_api_key' => ['str', ''],
                'force_channel' => ['str', ''], 'notice' => ['str', null],
                'admin_user' => ['str', 'admin'], 'admin_pass' => ['str', ''],
                'refer_type' => ['str', 'percentage'], 'refer_reward' => ['d2', '5.00'],
                'leaderboard_by' => ['str', 'spent'], 'miniapp_short' => ['str', ''],
                'support_url' => ['str', ''],
                'fab_enabled' => ['int', 1], 'ai_enabled' => ['int', 0], 'ai_api_key' => ['str', ''],
                'ai_model' => ['str', 'openai/gpt-4o-mini'], 'ai_info' => ['str', ''],
                'ai_welcome' => ['str', ''], 'ai_debug' => ['int', 0],
            ],
        ],
        'contact_links' => [
            'unique' => [],
            'cols' => [
                'id' => ['int', null], 'type' => ['str', 'custom'], 'title' => ['str', ''],
                'url' => ['str', ''], 'sort_order' => ['int', 0], 'status' => ['int', 1],
            ],
        ],
        'users' => [
            'unique' => ['chat_id'],
            'cols' => [
                'id' => ['int', null], 'chat_id' => ['str', null], 'username' => ['str', null],
                'first_name' => ['str', null], 'balance' => ['d2', '0.00'], 'total_spent' => ['d2', '0.00'],
                'refer_by' => ['str', null], 'is_banned' => ['int', 0], 'joined_at' => ['str', '__NOW__'],
                'ref_pending' => ['str', null], 'ref_paid' => ['int', 0], 'api_key' => ['str', null],
            ],
        ],
        'categories' => [
            'unique' => [],
            'cols' => [
                'id' => ['int', null], 'name' => ['str', null], 'icon' => ['str', null], 'status' => ['int', 1],
            ],
        ],
        'services' => [
            'unique' => [],
            'cols' => [
                'id' => ['int', null], 'category_id' => ['int', 0], 'api_service_id' => ['str', ''],
                'name' => ['str', ''], 'min_qty' => ['int', 1], 'max_qty' => ['int', 100000],
                'api_price' => ['d4', '0.0000'], 'sell_price' => ['d4', '0.0000'], 'status' => ['int', 1],
                'avg_time_value' => ['int', 0], 'avg_time_unit' => ['str', 'minutes'],
            ],
        ],
        'orders' => [
            'unique' => [],
            'cols' => [
                'id' => ['int', null], 'user_id' => ['int', 0], 'api_order_id' => ['str', null],
                'service_id' => ['int', 0], 'link' => ['str', ''], 'quantity' => ['int', 0],
                'charge' => ['d2', '0.00'], 'status' => ['str', 'Pending'], 'created_at' => ['str', '__NOW__'],
                'start_count' => ['str', '0'], 'remains' => ['str', '0'],
            ],
        ],
        'deposits' => [
            'unique' => ['trx_id'],
            'cols' => [
                'id' => ['int', null], 'user_id' => ['int', 0], 'method' => ['str', ''],
                'amount' => ['d2', '0.00'], 'trx_id' => ['str', ''], 'status' => ['str', 'Pending'],
                'created_at' => ['str', '__NOW__'], 'gw_ref' => ['str', ''],
            ],
        ],
        'gateways' => [
            'unique' => [],
            'cols' => [
                'id' => ['int', null], 'name' => ['str', ''], 'type' => ['str', ''], 'credentials' => ['str', null],
                'min_amount' => ['d2', '10.00'], 'max_amount' => ['d2', '10000.00'], 'status' => ['int', 1],
            ],
        ],
        'milestones' => [
            'unique' => [],
            'cols' => [
                'id' => ['int', null], 'title' => ['str', ''], 'type' => ['str', ''],
                'requirement' => ['d2', '0.00'], 'reward' => ['d2', '0.00'], 'status' => ['int', 1],
            ],
        ],
        'redeem_codes' => [
            'unique' => ['code'],
            'cols' => [
                'id' => ['int', null], 'code' => ['str', ''], 'reward' => ['d2', '0.00'],
                'max_uses' => ['int', 1], 'used' => ['int', 0], 'status' => ['int', 1],
            ],
        ],
        'channels' => [
            'unique' => ['chat_id'],
            'cols' => [
                'id' => ['int', null], 'chat_id' => ['str', ''], 'title' => ['str', ''],
                'link' => ['str', ''], 'status' => ['int', 1],
            ],
        ],
        'seen_channels' => [
            'unique' => ['chat_id'],
            'cols' => ['id' => ['int', null], 'chat_id' => ['str', ''], 'title' => ['str', '']],
        ],
        'commands' => [
            'unique' => ['command'],
            'cols' => ['id' => ['int', null], 'command' => ['str', ''], 'response' => ['str', '']],
        ],
        'user_milestones' => [
            'unique' => ['uk'],
            'cols' => ['id' => ['int', null], 'user_id' => ['int', 0], 'milestone_id' => ['int', 0], 'uk' => ['str', null]],
        ],
        'user_redeems' => [
            'unique' => ['uk'],
            'cols' => ['id' => ['int', null], 'user_id' => ['int', 0], 'code_id' => ['int', 0], 'uk' => ['str', null]],
        ],
    ];

    private $dir;
    private $lastId = 0;

    // per-statement evaluation state
    private $params = [];
    private $alias = [];

    public function __construct($dir)
    {
        $this->dir = rtrim($dir, '/\\');
        if (!is_dir($this->dir)) {
            if (!@mkdir($this->dir, 0755, true) && !is_dir($this->dir)) {
                throw new FileDBException("Cannot create data folder: " . $this->dir);
            }
        }
        if (!is_writable($this->dir)) {
            throw new FileDBException("Data folder is not writable: " . $this->dir);
        }
        $this->protectFolder();
    }

    public function getDir() { return $this->dir; }

    private function protectFolder()
    {
        $ht = $this->dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "# Block all web access to stored data\n"
                . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
                . "Options -Indexes\n");
        }
        $ix = $this->dir . '/index.html';
        if (!is_file($ix)) {
            @file_put_contents($ix, "<!DOCTYPE html><html><body>Forbidden</body></html>");
        }
    }

    public function isInstalled()
    {
        $d = $this->readTable('settings');
        foreach ($d['rows'] as $r) {
            if ((int)$r['id'] === 1) return true;
        }
        return false;
    }

    /* ---------------- PDO-like public API ---------------- */
    public function prepare($sql)
    {
        $parser = new FileDBParser($sql);
        return new FileDBStatement($this, $parser->parse());
    }

    public function query($sql)
    {
        $st = $this->prepare($sql);
        $st->execute();
        return $st;
    }

    public function exec($sql)
    {
        $st = $this->prepare($sql);
        $st->execute();
        return $st->rowCount();
    }

    public function lastInsertId() { return (string)$this->lastId; }
    public function setAttribute($a, $v) { return true; }
    public function beginTransaction() { return true; }
    public function commit() { return true; }
    public function rollBack() { return true; }
    public function inTransaction() { return false; }
    public function quote($s) { return "'" . str_replace("'", "''", (string)$s) . "'"; }

    /** Delete every row of a table (used by "force re-install"). */
    public function truncate($table)
    {
        $this->checkTable($table);
        $p = $this->path($table);
        if (is_file($p)) @unlink($p);
    }

    /* ---------------- storage ---------------- */
    private function checkTable($t)
    {
        if (!isset(self::$schema[$t])) {
            throw new FileDBException("Table '$t' doesn't exist");
        }
    }

    private function path($t)
    {
        return $this->dir . '/' . $t . '.json.php';
    }

    private function emptyData() { return ['auto' => 1, 'rows' => []]; }

    private function decode($t, $raw)
    {
        $d = $this->emptyData();
        if ($raw !== false && $raw !== '') {
            $nl = strpos($raw, "\n");
            $json = ($nl === false) ? '' : substr($raw, $nl + 1);
            $x = json_decode($json, true);
            if (is_array($x) && isset($x['rows']) && is_array($x['rows'])) {
                $d['rows'] = $x['rows'];
                $d['auto'] = isset($x['auto']) ? (int)$x['auto'] : 1;
            }
        }
        // make sure every column exists
        $cols = self::$schema[$t]['cols'];
        foreach ($d['rows'] as $i => $row) {
            foreach ($cols as $c => $def) {
                if (!array_key_exists($c, $row)) {
                    $row[$c] = ($def[1] === '__NOW__') ? null : $def[1];
                }
            }
            $d['rows'][$i] = $row;
        }
        $max = 0;
        foreach ($d['rows'] as $row) { if ((int)$row['id'] > $max) $max = (int)$row['id']; }
        if ($d['auto'] <= $max) $d['auto'] = $max + 1;
        return $d;
    }

    private function encode($d)
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        $lines = [];
        foreach ($d['rows'] as $r) {
            $j = json_encode($r, $flags);
            if ($j === false) throw new FileDBException("Could not encode row to JSON");
            $lines[] = $j;
        }
        return self::GUARD . '{"auto":' . (int)$d['auto'] . ',"rows":[' . "\n" . implode(",\n", $lines) . "\n]}\n";
    }

    private function readTable($t)
    {
        $this->checkTable($t);
        $p = $this->path($t);
        if (!is_file($p)) return $this->emptyData();
        $fh = @fopen($p, 'rb');
        if (!$fh) throw new FileDBException("Cannot read data file for '$t'");
        flock($fh, LOCK_SH);
        $raw = stream_get_contents($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        return $this->decode($t, $raw);
    }

    /** Lock a table, let $fn modify it, save only if $fn set $d['_dirty']. */
    private function mutate($t, $fn)
    {
        $this->checkTable($t);
        $p = $this->path($t);
        $fh = @fopen($p, 'c+');
        if (!$fh) throw new FileDBException("Cannot write data file for '$t' (check data folder permissions)");
        flock($fh, LOCK_EX);
        try {
            rewind($fh);
            $raw = stream_get_contents($fh);
            $d = $this->decode($t, $raw);
            $res = $fn($d);
            if (!empty($d['_dirty']) || $raw === '' || $raw === false) {
                unset($d['_dirty']);
                $out = $this->encode($d);
                rewind($fh);
                ftruncate($fh, 0);
                fwrite($fh, $out);
                fflush($fh);
            }
        } catch (Exception $e) {
            flock($fh, LOCK_UN);
            fclose($fh);
            throw $e;
        }
        flock($fh, LOCK_UN);
        fclose($fh);
        return $res;
    }

    /* ---------------- execution ---------------- */
    public function runAst($ast, $params)
    {
        $this->params = $params;
        $this->alias = [];
        switch ($ast['type']) {
            case 'ddl':
                return ['rows' => [], 'count' => 0];
            case 'select':
                $rows = $this->execSelect($ast);
                return ['rows' => $rows, 'count' => count($rows)];
            case 'insert':
                $this->execInsert($ast);
                return ['rows' => [], 'count' => 1];
            case 'update':
                return ['rows' => [], 'count' => $this->execUpdate($ast)];
            case 'delete':
                return ['rows' => [], 'count' => $this->execDelete($ast)];
        }
        throw new FileDBException("Unsupported statement");
    }

    private function newCtx($r) { return ['r' => $r, 'g' => null, 'o' => null]; }

    private function truthy($v) { return $v !== null && $v !== false && $v != 0 && $v !== ''; }

    private function castValue($type, $v)
    {
        if ($v === null) return null;
        if (is_bool($v)) $v = $v ? 1 : 0;
        switch ($type) {
            case 'int':
                return (int)$v;
            case 'd2':
            case 'd4':
                $s = number_format((float)$v, $type === 'd2' ? 2 : 4, '.', '');
                if (preg_match('/^-0\.0+$/', $s)) $s = ltrim($s, '-');
                return $s;
            default:
                return (string)$v;
        }
    }

    /* ----- INSERT ----- */
    private function execInsert($ast)
    {
        $t = $ast['table'];
        $this->checkTable($t);
        $cols = self::$schema[$t]['cols'];
        $vals = [];
        foreach ($ast['cols'] as $i => $c) {
            if (!isset($cols[$c])) throw new FileDBException("Unknown column '$c' in '$t'");
            $vals[$c] = $this->ev($ast['vals'][$i], $this->newCtx([]));
        }
        $self = $this;
        $id = $this->mutate($t, function (&$d) use ($self, $t, $cols, $vals) {
            $row = [];
            foreach ($cols as $c => $def) {
                if (array_key_exists($c, $vals)) {
                    $row[$c] = $self->castValuePublic($def[0], $vals[$c]);
                } else {
                    $row[$c] = ($def[1] === '__NOW__') ? date('Y-m-d H:i:s') : $def[1];
                }
            }
            if (!isset($vals['id']) || (int)$vals['id'] === 0) {
                $row['id'] = (int)$d['auto'];
            } else {
                $row['id'] = (int)$vals['id'];
                foreach ($d['rows'] as $r) {
                    if ((int)$r['id'] === $row['id']) {
                        throw new FileDBException("Duplicate entry '" . $row['id'] . "' for key 'PRIMARY'", 1062);
                    }
                }
            }
            foreach (FileDB::$schema[$t]['unique'] as $uc) {
                if ($row[$uc] === null) continue;
                foreach ($d['rows'] as $r) {
                    if ($r[$uc] !== null && $self->cmpPublic($r[$uc], $row[$uc]) === 0) {
                        throw new FileDBException("Duplicate entry '" . $row[$uc] . "' for key '$uc'", 1062);
                    }
                }
            }
            $d['auto'] = max((int)$d['auto'], $row['id'] + 1);
            $d['rows'][] = $row;
            $d['_dirty'] = true;
            return $row['id'];
        });
        $this->lastId = $id;
    }

    public function castValuePublic($type, $v) { return $this->castValue($type, $v); }
    public function cmpPublic($a, $b) { return $this->cmp($a, $b); }

    /* ----- UPDATE ----- */
    private function execUpdate($ast)
    {
        $t = $ast['table'];
        $this->checkTable($t);
        $cols = self::$schema[$t]['cols'];
        foreach ($ast['set'] as $s) {
            if (!isset($cols[$s[0]])) throw new FileDBException("Unknown column '" . $s[0] . "' in '$t'");
        }
        $this->alias = [$t => $t];
        $self = $this;
        return $this->mutate($t, function (&$d) use ($self, $ast, $t, $cols) {
            $n = 0;
            foreach ($d['rows'] as $i => $row) {
                $c = $self->ctxPublic([$t => $row]);
                if ($ast['where'] !== null && !$self->truthyPublic($self->evPublic($ast['where'], $c))) continue;
                $new = [];
                foreach ($ast['set'] as $s) {
                    $new[$s[0]] = $self->castValuePublic($cols[$s[0]][0], $self->evPublic($s[1], $c));
                }
                $d['rows'][$i] = array_merge($row, $new);
                $n++;
            }
            if ($n > 0) $d['_dirty'] = true;
            return $n;
        });
    }

    /* ----- DELETE ----- */
    private function execDelete($ast)
    {
        $t = $ast['table'];
        $this->checkTable($t);
        $this->alias = [$t => $t];
        $self = $this;
        return $this->mutate($t, function (&$d) use ($self, $ast, $t) {
            $keep = [];
            $n = 0;
            foreach ($d['rows'] as $row) {
                $c = $self->ctxPublic([$t => $row]);
                if ($ast['where'] === null || $self->truthyPublic($self->evPublic($ast['where'], $c))) {
                    $n++;
                } else {
                    $keep[] = $row;
                }
            }
            if ($n > 0) {
                $d['rows'] = $keep;
                $d['_dirty'] = true;
            }
            return $n;
        });
    }

    public function ctxPublic($r) { return $this->newCtx($r); }
    public function truthyPublic($v) { return $this->truthy($v); }
    public function evPublic($n, $c) { return $this->ev($n, $c); }

    /* ----- SELECT ----- */
    private function execSelect($ast)
    {
        // tables
        $this->alias = [$ast['from']['alias'] => $ast['from']['table']];
        foreach ($ast['joins'] as $j) $this->alias[$j['alias']] = $j['table'];

        $data = [];
        foreach ($this->alias as $a => $tbl) {
            $this->checkTable($tbl);
            if (!isset($data[$tbl])) $data[$tbl] = $this->readTable($tbl)['rows'];
        }

        $fa = $ast['from']['alias'];
        $ctxs = [];
        foreach ($data[$ast['from']['table']] as $row) {
            $ctxs[] = $this->newCtx([$fa => $row]);
        }

        // joins
        foreach ($ast['joins'] as $j) {
            $ja = $j['alias'];
            $jrows = $data[$j['table']];
            $plan = $this->hashPlan($j['on'], $ja);
            $new = [];
            $idx = null;
            if ($plan) {
                $idx = [];
                foreach ($jrows as $jr) {
                    $k = $this->hkey($this->ev($plan['right'], $this->newCtx([$ja => $jr])));
                    if ($k !== null) $idx[$k][] = $jr;
                }
            }
            foreach ($ctxs as $c) {
                $matches = [];
                if ($plan) {
                    $k = $this->hkey($this->ev($plan['left'], $c));
                    if ($k !== null && isset($idx[$k])) $matches = $idx[$k];
                } else {
                    foreach ($jrows as $jr) {
                        $tc = $c;
                        $tc['r'][$ja] = $jr;
                        if ($this->truthy($this->ev($j['on'], $tc))) $matches[] = $jr;
                    }
                }
                if ($matches) {
                    foreach ($matches as $jr) {
                        $nc = $c;
                        $nc['r'][$ja] = $jr;
                        $new[] = $nc;
                    }
                } elseif ($j['jtype'] === 'left') {
                    $nc = $c;
                    $nc['r'][$ja] = null;
                    $new[] = $nc;
                }
            }
            $ctxs = $new;
        }

        // where
        if ($ast['where'] !== null) {
            $f = [];
            foreach ($ctxs as $c) {
                if ($this->truthy($this->ev($ast['where'], $c))) $f[] = $c;
            }
            $ctxs = $f;
        }

        // aggregate / group
        $aggMode = !empty($ast['group']) || $this->containsAgg($ast['having']);
        if (!$aggMode) {
            foreach ($ast['items'] as $it) {
                if (empty($it['star']) && $this->containsAgg($it['e'])) { $aggMode = true; break; }
            }
        }
        if (!$aggMode) {
            foreach ($ast['order'] as $o) {
                if ($this->containsAgg($o['e'])) { $aggMode = true; break; }
            }
        }

        $units = [];
        if ($aggMode) {
            $groups = [];
            if (!empty($ast['group'])) {
                foreach ($ctxs as $c) {
                    $parts = [];
                    foreach ($ast['group'] as $g) {
                        $k = $this->hkey($this->ev($g, $c));
                        $parts[] = ($k === null) ? "\0N" : $k;
                    }
                    $groups[implode("\x1f", $parts)][] = $c;
                }
            } else {
                $groups = [$ctxs];
            }
            foreach ($groups as $list) {
                if ($list) {
                    $u = $list[0];
                } else {
                    $blank = [];
                    foreach ($this->alias as $a => $tbl) $blank[$a] = null;
                    $u = $this->newCtx($blank);
                }
                $u['g'] = $list;
                $units[] = $u;
            }
        } else {
            $units = $ctxs;
        }

        // select list
        $results = [];
        foreach ($units as $u) {
            $out = [];
            foreach ($ast['items'] as $it) {
                if (!empty($it['star'])) {
                    foreach ($this->alias as $a => $tbl) {
                        if ($it['t'] !== null && $it['t'] !== $a) continue;
                        $row = isset($u['r'][$a]) ? $u['r'][$a] : null;
                        foreach (self::$schema[$tbl]['cols'] as $col => $def) {
                            $out[$col] = ($row === null) ? null : (array_key_exists($col, $row) ? $row[$col] : null);
                        }
                    }
                } else {
                    $out[$it['name']] = $this->ev($it['e'], $u);
                }
            }
            $u['o'] = $out;
            if ($ast['having'] !== null && !$this->truthy($this->ev($ast['having'], $u))) continue;
            $results[] = ['u' => $u, 'out' => $out];
        }

        // order by
        if (!empty($ast['order'])) {
            foreach ($results as $i => $r) {
                $keys = [];
                foreach ($ast['order'] as $o) $keys[] = $this->ev($o['e'], $r['u']);
                $results[$i]['keys'] = $keys;
                $results[$i]['idx'] = $i;
            }
            $orders = $ast['order'];
            $self = $this;
            usort($results, function ($a, $b) use ($orders, $self) {
                foreach ($orders as $k => $o) {
                    $x = $a['keys'][$k];
                    $y = $b['keys'][$k];
                    if ($x === null && $y === null) $c = 0;
                    elseif ($x === null) $c = -1;
                    elseif ($y === null) $c = 1;
                    else $c = $self->cmpPublic($x, $y);
                    if ($c !== 0) return ($o['dir'] === 'DESC') ? -$c : $c;
                }
                return $a['idx'] - $b['idx'];
            });
        }

        $rows = [];
        foreach ($results as $r) $rows[] = $r['out'];

        // limit / offset
        $offset = 0;
        if ($ast['offset'] !== null) $offset = max(0, (int)$this->ev($ast['offset'], $this->newCtx([])));
        if ($ast['limit'] !== null) {
            $limit = (int)$this->ev($ast['limit'], $this->newCtx([]));
            $rows = array_slice($rows, $offset, max(0, $limit));
        } elseif ($offset > 0) {
            $rows = array_slice($rows, $offset);
        }
        return $rows;
    }

    private function hashPlan($on, $ja)
    {
        if (!is_array($on) || $on['k'] !== 'bin' || $on['op'] !== '=') return null;
        $l = $on['l'];
        $r = $on['r'];
        if ($l['k'] !== 'col' || $r['k'] !== 'col') return null;
        if ($l['t'] === $ja && $r['t'] !== null && $r['t'] !== $ja) return ['left' => $r, 'right' => $l];
        if ($r['t'] === $ja && $l['t'] !== null && $l['t'] !== $ja) return ['left' => $l, 'right' => $r];
        return null;
    }

    private function hkey($v)
    {
        if ($v === null) return null;
        if (is_bool($v)) $v = $v ? 1 : 0;
        if (is_numeric($v)) return 'n' . (string)((float)$v);
        return 's' . $this->lower((string)$v);
    }

    private function lower($s)
    {
        return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    }

    private function containsAgg($n)
    {
        if (!is_array($n)) return false;
        if (isset($n['k']) && $n['k'] === 'fn' && in_array($n['n'], ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'], true)) {
            return true;
        }
        foreach ($n as $v) {
            if (is_array($v) && $this->containsAgg($v)) return true;
        }
        return false;
    }

    /* ---------------- expression evaluation ---------------- */
    private function cmp($a, $b)
    {
        if (is_bool($a)) $a = $a ? 1 : 0;
        if (is_bool($b)) $b = $b ? 1 : 0;
        if (is_numeric($a) && is_numeric($b)) {
            $x = (float)$a;
            $y = (float)$b;
            return $x < $y ? -1 : ($x > $y ? 1 : 0);
        }
        $x = $this->lower((string)$a);
        $y = $this->lower((string)$b);
        $c = strcmp($x, $y);
        return $c < 0 ? -1 : ($c > 0 ? 1 : 0);
    }

    private function num($v)
    {
        if (is_bool($v)) return $v ? 1 : 0;
        return is_numeric($v) ? $v + 0 : 0;
    }

    private function col($n, $c)
    {
        $name = $n['n'];
        if ($n['t'] !== null) {
            $a = $n['t'];
            if (!array_key_exists($a, $c['r'])) {
                throw new FileDBException("Unknown table alias '$a'");
            }
            $row = $c['r'][$a];
            if ($row === null) return null;
            return array_key_exists($name, $row) ? $row[$name] : null;
        }
        if ($c['o'] !== null && array_key_exists($name, $c['o'])) return $c['o'][$name];
        foreach ($this->alias as $a => $tbl) {
            if (isset(self::$schema[$tbl]['cols'][$name])) {
                $row = isset($c['r'][$a]) ? $c['r'][$a] : null;
                if ($row === null) return null;
                return array_key_exists($name, $row) ? $row[$name] : null;
            }
        }
        throw new FileDBException("Unknown column '$name'");
    }

    private function ev($n, $c)
    {
        switch ($n['k']) {
            case 'lit':
                return $n['v'];
            case 'param':
                return array_key_exists($n['i'], $this->params) ? $this->params[$n['i']] : null;
            case 'col':
                return $this->col($n, $c);
            case 'and':
                $l = $this->ev($n['l'], $c);
                if ($l !== null && !$this->truthy($l)) return false;
                $r = $this->ev($n['r'], $c);
                if ($r !== null && !$this->truthy($r)) return false;
                if ($l === null || $r === null) return null;
                return true;
            case 'or':
                $l = $this->ev($n['l'], $c);
                if ($this->truthy($l)) return true;
                $r = $this->ev($n['r'], $c);
                if ($this->truthy($r)) return true;
                if ($l === null || $r === null) return null;
                return false;
            case 'not':
                $v = $this->ev($n['e'], $c);
                return $v === null ? null : !$this->truthy($v);
            case 'isnull':
                $v = $this->ev($n['e'], $c);
                $res = ($v === null);
                return $n['neg'] ? !$res : $res;
            case 'in':
                $v = $this->ev($n['e'], $c);
                if ($v === null) return null;
                $found = false;
                foreach ($n['list'] as $x) {
                    $xv = $this->ev($x, $c);
                    if ($xv !== null && $this->cmp($v, $xv) === 0) { $found = true; break; }
                }
                return $n['neg'] ? !$found : $found;
            case 'like':
                $v = $this->ev($n['e'], $c);
                $p = $this->ev($n['p'], $c);
                if ($v === null || $p === null) return null;
                $re = '';
                $pat = (string)$p;
                for ($i = 0, $L = strlen($pat); $i < $L; $i++) {
                    $ch = $pat[$i];
                    if ($ch === '%') $re .= '.*';
                    elseif ($ch === '_') $re .= '.';
                    else $re .= preg_quote($ch, '/');
                }
                $m = (bool)preg_match('/^' . $re . '$/isu', (string)$v);
                return $n['neg'] ? !$m : $m;
            case 'bin':
                $l = $this->ev($n['l'], $c);
                $r = $this->ev($n['r'], $c);
                if ($l === null || $r === null) return null;
                $x = $this->cmp($l, $r);
                switch ($n['op']) {
                    case '=': return $x === 0;
                    case '!=':
                    case '<>': return $x !== 0;
                    case '<': return $x < 0;
                    case '>': return $x > 0;
                    case '<=': return $x <= 0;
                    case '>=': return $x >= 0;
                }
                return null;
            case 'arith':
                $l = $this->ev($n['l'], $c);
                $r = $this->ev($n['r'], $c);
                if ($l === null || $r === null) return null;
                $a = $this->num($l);
                $b = $this->num($r);
                switch ($n['op']) {
                    case '+': return $a + $b;
                    case '-': return $a - $b;
                    case '*': return $a * $b;
                    case '/': return $b == 0 ? null : $a / $b;
                    case '%': return $b == 0 ? null : fmod($a, $b);
                }
                return null;
            case 'neg':
                $v = $this->ev($n['e'], $c);
                return $v === null ? null : -$this->num($v);
            case 'case':
                foreach ($n['whens'] as $w) {
                    if ($this->truthy($this->ev($w[0], $c))) return $this->ev($w[1], $c);
                }
                return $n['else'] !== null ? $this->ev($n['else'], $c) : null;
            case 'fn':
                return $this->callFn($n, $c);
        }
        throw new FileDBException("Unsupported expression");
    }

    private function callFn($n, $c)
    {
        $name = $n['n'];

        if (in_array($name, ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'], true)) {
            $group = ($c['g'] !== null) ? $c['g'] : [$c];

            if ($name === 'COUNT' && $n['star']) return count($group);
            if (empty($n['args'])) throw new FileDBException("$name() needs an argument");

            $vals = [];
            foreach ($group as $gc) {
                $v = $this->ev($n['args'][0], $gc);
                if ($v !== null) $vals[] = $v;
            }
            if ($n['distinct']) {
                $seen = [];
                $uniq = [];
                foreach ($vals as $v) {
                    $k = $this->hkey($v);
                    if (!isset($seen[$k])) { $seen[$k] = true; $uniq[] = $v; }
                }
                $vals = $uniq;
            }
            if ($name === 'COUNT') return count($vals);
            if (!$vals) return null;
            if ($name === 'SUM' || $name === 'AVG') {
                $sum = 0;
                foreach ($vals as $v) $sum += $this->num($v);
                if ($name === 'AVG') return $sum / count($vals);
                return is_int($sum) ? $sum : round($sum, 4);
            }
            $best = $vals[0];
            foreach ($vals as $v) {
                $cm = $this->cmp($v, $best);
                if (($name === 'MIN' && $cm < 0) || ($name === 'MAX' && $cm > 0)) $best = $v;
            }
            return $best;
        }

        $args = [];
        foreach ($n['args'] as $a) $args[] = $this->ev($a, $c);

        switch ($name) {
            case 'COALESCE':
            case 'IFNULL':
                foreach ($args as $v) { if ($v !== null) return $v; }
                return null;
            case 'FIELD':
                if (!$args || $args[0] === null) return 0;
                for ($i = 1; $i < count($args); $i++) {
                    if ($args[$i] !== null && $this->cmp($args[0], $args[$i]) === 0) return $i;
                }
                return 0;
            case 'NOW':
                return date('Y-m-d H:i:s');
            case 'UPPER':
                return $args[0] === null ? null : strtoupper((string)$args[0]);
            case 'LOWER':
                return $args[0] === null ? null : $this->lower((string)$args[0]);
            case 'LENGTH':
                return $args[0] === null ? null : strlen((string)$args[0]);
            case 'ABS':
                return $args[0] === null ? null : abs($this->num($args[0]));
            case 'ROUND':
                return $args[0] === null ? null : round($this->num($args[0]), isset($args[1]) ? (int)$args[1] : 0);
            case 'CONCAT':
                $s = '';
                foreach ($args as $v) { if ($v === null) return null; $s .= (string)$v; }
                return $s;
            case 'IF':
                return $this->truthy($args[0]) ? $args[1] : (isset($args[2]) ? $args[2] : null);
        }
        throw new FileDBException("Unsupported SQL function $name()");
    }
}

/* ====================================================================
 *  Helper: append to a log file that cannot be read through the web
 * ==================================================================== */
function filedb_log_append($file, $text)
{
    $new = !is_file($file);
    $data = ($new ? FileDB::GUARD : '') . $text;
    @file_put_contents($file, $data, FILE_APPEND | LOCK_EX);
}
