<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_aivideoactivity\local;

/**
 * Server-side question player: what a learner is sent, and how each answer is checked.
 *
 * Learners never receive correct answers, explanations or feedback audio. Options are shuffled here, in an order
 * fixed per attempt and question, and every answer is checked against the stored question on the server.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class player {
    /** Question types answered one item at a time (each item checked as it is answered). */
    const STEP_TYPES = ['truefalseswipe', 'columnsort', 'categorysort'];

    /**
     * Decode a stored question record into its full question data.
     *
     * @param \stdClass $record aivideoactivity_questions row
     * @return array
     */
    public static function full_question(\stdClass $record): array {
        $audiodata = !empty($record->audiodata) ? json_decode($record->audiodata, true) : null;
        $q = !empty($record->questiondata) ? json_decode($record->questiondata, true) : null;
        if (!is_array($q)) {
            $q = [
                'type' => 'mcq',
                'question' => (string)$record->questiontext,
                'options' => [$record->answer1, $record->answer2, $record->answer3, $record->answer4],
                'explanations' => [$record->feedback1, $record->feedback2, $record->feedback3, $record->feedback4],
                'correctAnswer' => (int)$record->correctanswer,
            ];
        }
        $q['id'] = (int)$record->id;
        $q['questionnumber'] = (int)$record->questionnumber;
        if (is_array($audiodata)) {
            $q['audioData'] = $audiodata;
        }
        if (empty($q['type'])) {
            $q['type'] = 'mcq';
        }
        if (isset($q['statements']) && is_string($q['statements'])) {
            $q['statements'] = json_decode($q['statements'], true) ?: [];
        }
        if ($q['type'] === 'cardselect') {
            $q = self::align_cardselect($q);
        }
        return $q;
    }

    /**
     * Put a card select question's "Correct." explanation and clip on the correct card.
     *
     * Older questions can hold the correct card's text and narration in slot 0 whatever the correct card is.
     *
     * @param array $q question data
     * @return array
     */
    public static function align_cardselect(array $q): array {
        $cards = $q['cards'] ?? [];
        $n = is_array($cards) ? count($cards) : 0;
        $cidx = self::correct_index($q, $n);
        $expl = (isset($q['explanations']) && is_array($q['explanations']) && count($q['explanations']) === $n)
            ? array_values($q['explanations']) : null;
        $audio = (isset($q['audioData']) && is_array($q['audioData']) && count($q['audioData']) === $n)
            ? array_values($q['audioData']) : null;
        $iscorrecttext = function ($t) {
            return stripos(trim((string)$t), 'correct') === 0;
        };
        if ($expl && !$iscorrecttext($expl[$cidx] ?? '')) {
            foreach ($expl as $i => $t) {
                if ($iscorrecttext($t)) {
                    [$expl[$i], $expl[$cidx]] = [$expl[$cidx], $expl[$i]];
                    if ($audio) {
                        [$audio[$i], $audio[$cidx]] = [$audio[$cidx], $audio[$i]];
                    }
                    break;
                }
            }
        } else if ($audio && $cidx !== 0) {
            $a0 = (string)($audio[0] ?? '');
            $ac = (string)($audio[$cidx] ?? '');
            if ($a0 !== '' && $ac !== '' && strlen($a0) > strlen($ac) * 1.1) {
                [$audio[0], $audio[$cidx]] = [$audio[$cidx], $audio[0]];
            }
        }
        if ($expl) {
            foreach ($expl as $i => $t) {
                if ($i !== $cidx && $iscorrecttext($t)) {
                    $body = trim(preg_replace('/^correct[.:!]?\s*/i', '', (string)$t));
                    $expl[$i] = get_string('feedback_incorrectprefix', 'mod_aivideoactivity') . ' ' .
                        ($body !== '' ? $body : self::card_fallback($cards[$i] ?? []));
                }
            }
            $q['explanations'] = $expl;
        }
        if ($audio) {
            $q['audioData'] = $audio;
        }
        return $q;
    }

    /**
     * The index of the correct option or card.
     *
     * @param array $q question data
     * @param int $count number of options
     * @return int
     */
    public static function correct_index(array $q, int $count): int {
        if (($q['type'] ?? 'mcq') === 'cardselect') {
            $raw = $q['correctIndex'] ?? 0;
        } else {
            $raw = $q['correctAnswer'] ?? ($q['correctIndex'] ?? 0);
        }
        $idx = is_numeric($raw) ? (int)$raw : 0;
        return ($idx >= 0 && $idx < max(1, $count)) ? $idx : 0;
    }

    /**
     * A fixed shuffle for one attempt and question: display position => original index.
     *
     * @param int $count number of items
     * @param string $seed seed text
     * @param bool $avoididentity never return the original order when there is more than one item
     * @return int[]
     */
    public static function permutation(int $count, string $seed, bool $avoididentity = false): array {
        global $CFG;
        $keys = [];
        for ($i = 0; $i < $count; $i++) {
            $keys[$i] = hash('sha256', ($CFG->siteidentifier ?? '') . '|' . $seed . '|' . $i);
        }
        asort($keys);
        $perm = array_map('intval', array_keys($keys));
        if ($avoididentity && $count > 1 && $perm === range(0, $count - 1)) {
            $perm[] = array_shift($perm);
        }
        return $perm;
    }

    /**
     * Seed for a question's shuffles within an attempt.
     *
     * @param int $attemptid attempt id (0 outside an attempt)
     * @param int $questionid question id
     * @param string $what which list
     * @return string
     */
    protected static function seed(int $attemptid, int $questionid, string $what): string {
        return $attemptid . ':' . $questionid . ':' . $what;
    }

    /**
     * What a learner's player is sent for one question: the texts only, no answers.
     *
     * @param array $q full question data
     * @param int $attemptid attempt id
     * @return array
     */
    public static function learner_view(array $q, int $attemptid): array {
        $type = $q['type'] ?? 'mcq';
        $qid = (int)($q['id'] ?? 0);
        $out = [
            'id' => $qid,
            'questionnumber' => (int)($q['questionnumber'] ?? 0),
            'type' => $type,
            'question' => (string)($q['question'] ?? ''),
            'timestamp_seconds' => isset($q['timestamp_seconds']) && is_numeric($q['timestamp_seconds'])
                ? (int)$q['timestamp_seconds'] : null,
            'hasaudio' => !empty($q['audioData']),
        ];
        switch ($type) {
            case 'mcq':
                $opts = array_values($q['options'] ?? []);
                $out['options'] = [];
                foreach (self::permutation(count($opts), self::seed($attemptid, $qid, 'options')) as $orig) {
                    $out['options'][] = (string)$opts[$orig];
                }
                break;
            case 'cardselect':
                $cards = array_values($q['cards'] ?? []);
                $out['cards'] = [];
                foreach (self::permutation(count($cards), self::seed($attemptid, $qid, 'cards')) as $orig) {
                    $c = $cards[$orig];
                    $out['cards'][] = [
                        'label' => (string)($c['label'] ?? ''),
                        'description' => (string)($c['description'] ?? ''),
                        'icon' => (string)($c['icon'] ?? 'star'),
                    ];
                }
                break;
            case 'matching':
                $pairs = array_values($q['pairs'] ?? []);
                $out['left'] = array_map(function ($p) {
                    return (string)($p['left'] ?? '');
                }, $pairs);
                $out['right'] = [];
                foreach (self::permutation(count($pairs), self::seed($attemptid, $qid, 'right')) as $orig) {
                    $out['right'][] = (string)($pairs[$orig]['right'] ?? '');
                }
                break;
            case 'ordering':
                $items = array_values($q['items'] ?? []);
                $out['items'] = [];
                foreach (self::permutation(count($items), self::seed($attemptid, $qid, 'order'), true) as $orig) {
                    $out['items'][] = (string)$items[$orig];
                }
                break;
            case 'columnsort':
            case 'categorysort':
                $items = array_values($q['items'] ?? []);
                $out['items'] = [];
                foreach (self::permutation(count($items), self::seed($attemptid, $qid, 'sort')) as $orig) {
                    $out['items'][] = ['text' => (string)($items[$orig]['text'] ?? '')];
                }
                if ($type === 'columnsort') {
                    $out['columnA'] = (string)($q['columnA'] ?? '');
                    $out['columnB'] = (string)($q['columnB'] ?? '');
                } else {
                    $out['categories'] = array_values(array_map('strval', $q['categories'] ?? []));
                }
                break;
            case 'flashcards':
                // Study cards: the back of a card is meant to be read, and nothing on them is marked.
                $out['cards'] = array_map(function ($c) {
                    return ['front' => (string)($c['front'] ?? ''), 'back' => (string)($c['back'] ?? '')];
                }, array_values($q['cards'] ?? []));
                break;
            case 'truefalseswipe':
                $out['statements'] = array_map(function ($s) {
                    return ['text' => (string)($s['text'] ?? '')];
                }, array_values($q['statements'] ?? []));
                break;
            case 'fillinblank':
                $blanks = array_values($q['blanks'] ?? []);
                $words = array_merge(array_map(function ($b) {
                    return (string)($b['answer'] ?? '');
                }, $blanks), array_map('strval', array_values($q['distractors'] ?? [])));
                $out['text'] = (string)($q['text'] ?? '');
                $out['blankcount'] = count($blanks);
                $out['words'] = [];
                foreach (self::permutation(count($words), self::seed($attemptid, $qid, 'words')) as $orig) {
                    $out['words'][] = $words[$orig];
                }
                break;
        }
        return $out;
    }

    /**
     * Check one item of a step question (a true/false statement, or an item placed in a column or category).
     *
     * @param array $q full question data
     * @param int $attemptid attempt id
     * @param int $item item position as the learner was shown it
     * @param string $choice the learner's choice ('true'/'false', column 'A'/'B', or category index)
     * @param bool $reveal whether a wrong answer may show the right one (first attempt only scoring)
     * @return array ['correct' => bool, 'item' => original index, 'answer' => ?, 'explanation' => ?]
     */
    public static function check_step(array $q, int $attemptid, int $item, string $choice, bool $reveal): array {
        $type = $q['type'] ?? '';
        $qid = (int)($q['id'] ?? 0);
        if ($type === 'truefalseswipe') {
            $stmts = array_values($q['statements'] ?? []);
            if (!isset($stmts[$item])) {
                throw new \invalid_parameter_exception('item');
            }
            $truth = self::truthy($stmts[$item]['correct'] ?? false);
            $correct = ($choice === 'true') === $truth;
            $res = ['correct' => $correct, 'item' => $item];
            if ($correct || $reveal) {
                $res['answer'] = $truth;
                $res['explanation'] = (string)($stmts[$item]['explanation'] ?? '');
            }
            return $res;
        }
        if ($type === 'columnsort' || $type === 'categorysort') {
            $items = array_values($q['items'] ?? []);
            $perm = self::permutation(count($items), self::seed($attemptid, $qid, 'sort'));
            if (!isset($perm[$item])) {
                throw new \invalid_parameter_exception('item');
            }
            $orig = $perm[$item];
            $it = $items[$orig];
            if ($type === 'columnsort') {
                $correct = strtoupper((string)($it['column'] ?? '')) === strtoupper($choice);
            } else {
                $cats = array_values($q['categories'] ?? []);
                $chosen = (int)$choice;
                $cat = $it['category'] ?? null;
                $correct = (is_numeric($cat) && (int)$cat === $chosen)
                    || (isset($cats[$chosen]) && (string)$cat === (string)$cats[$chosen]);
            }
            return ['correct' => $correct, 'item' => $orig];
        }
        throw new \invalid_parameter_exception('type');
    }

    /**
     * Check a whole answer and build the feedback the player shows.
     *
     * @param array $q full question data
     * @param int $attemptid attempt id
     * @param array $response the learner's answer (shape depends on the question type)
     * @param array $steps recorded step results for step questions: original item index => ['first'=>bool,'solved'=>bool]
     * @param bool $firstonly first attempt only scoring
     * @return array feedback: iscorrect, and per type correct/items/explanation/audio
     */
    public static function grade(array $q, int $attemptid, array $response, array $steps, bool $firstonly): array {
        $type = $q['type'] ?? 'mcq';
        $qid = (int)($q['id'] ?? 0);
        $audio = is_array($q['audioData'] ?? null) ? array_values($q['audioData']) : [];
        $fb = ['iscorrect' => false, 'explanation' => '', 'audio' => ''];
        switch ($type) {
            case 'mcq':
            case 'cardselect':
                $list = array_values($q[$type === 'mcq' ? 'options' : 'cards'] ?? []);
                $perm = self::permutation(count($list), self::seed($attemptid, $qid, $type === 'mcq' ? 'options' : 'cards'));
                $choice = (int)($response['choice'] ?? -1);
                if (!isset($perm[$choice])) {
                    throw new \invalid_parameter_exception('choice');
                }
                $orig = $perm[$choice];
                $cidx = self::correct_index($q, count($list));
                $fb['iscorrect'] = ($orig === $cidx);
                if ($fb['iscorrect'] || $firstonly) {
                    // The right option is shown once it can no longer help: retry mode keeps it hidden.
                    $fb['correct'] = (int)array_search($cidx, $perm, true);
                }
                $fb['original'] = $orig;
                if ($type === 'mcq') {
                    $fb['explanation'] = (string)($q['explanations'][$orig] ?? '');
                    $fb['audio'] = (string)($audio[$orig] ?? '');
                } else {
                    $fb['explanation'] = self::card_explanation($q, $orig, $fb['iscorrect']);
                    if (count($audio) === count($list) && count($audio) > 1) {
                        $fb['audio'] = (string)($audio[$orig] ?? '');
                        $fb['audiomissing'] = ($fb['audio'] === '');
                    } else if (!empty($audio[0]) && ($fb['iscorrect'] || $firstonly)) {
                        // An older question with one clip, which narrates the correct card.
                        $fb['audio'] = (string)$audio[0];
                    } else {
                        $fb['audiomissing'] = true;
                    }
                }
                return $fb;

            case 'matching':
                $pairs = array_values($q['pairs'] ?? []);
                $perm = self::permutation(count($pairs), self::seed($attemptid, $qid, 'right'));
                $given = is_array($response['pairs'] ?? null) ? $response['pairs'] : [];
                $items = [];
                foreach ($pairs as $left => $unused) {
                    $shown = $given[$left] ?? ($given[(string)$left] ?? null);
                    $items[$left] = is_numeric($shown) && isset($perm[(int)$shown]) && $perm[(int)$shown] === $left;
                }
                $fb['items'] = array_values($items);
                $fb['iscorrect'] = !empty($items) && !in_array(false, $items, true);
                break;

            case 'ordering':
                $list = array_values($q['items'] ?? []);
                $perm = self::permutation(count($list), self::seed($attemptid, $qid, 'order'), true);
                $order = array_values(is_array($response['order'] ?? null) ? $response['order'] : []);
                $items = [];
                foreach ($list as $pos => $unused) {
                    $shown = $order[$pos] ?? null;
                    $items[$pos] = is_numeric($shown) && isset($perm[(int)$shown]) && $perm[(int)$shown] === $pos;
                }
                $fb['items'] = array_values($items);
                $fb['iscorrect'] = !empty($items) && !in_array(false, $items, true);
                break;

            case 'fillinblank':
                $blanks = array_values($q['blanks'] ?? []);
                $given = array_values(is_array($response['blanks'] ?? null) ? $response['blanks'] : []);
                $items = [];
                foreach ($blanks as $b => $blank) {
                    $items[$b] = isset($given[$b]) && (string)$given[$b] === (string)($blank['answer'] ?? '');
                }
                $fb['items'] = array_values($items);
                $fb['iscorrect'] = !empty($items) && !in_array(false, $items, true);
                break;

            case 'truefalseswipe':
            case 'columnsort':
            case 'categorysort':
                $count = count(array_values($q[$type === 'truefalseswipe' ? 'statements' : 'items'] ?? []));
                $ok = $count > 0;
                for ($i = 0; $i < $count; $i++) {
                    $s = $steps[$i] ?? null;
                    $flag = ($type === 'truefalseswipe' && $firstonly) ? 'first' : 'solved';
                    if (!$s || empty($s[$flag])) {
                        $ok = false;
                    }
                }
                $fb['iscorrect'] = $ok;
                break;

            case 'flashcards':
                // Study cards have no right answer: finishing the deck counts. The learner's own
                // "Got it" / "Still learning" is feedback for them only and never changes the grade.
                $fb['iscorrect'] = true;
                break;
        }
        if ($fb['iscorrect'] || $firstonly || in_array($type, self::STEP_TYPES, true) || $type === 'flashcards') {
            $fb['explanation'] = (string)($q['explanation'] ?? '');
            $fb['audio'] = (string)($audio[0] ?? '');
        }
        return $fb;
    }

    /**
     * The explanation for a card the learner picked.
     *
     * @param array $q full question data
     * @param int $orig original card index
     * @param bool $iscorrect whether it is the correct card
     * @return string
     */
    public static function card_explanation(array $q, int $orig, bool $iscorrect): string {
        $cards = array_values($q['cards'] ?? []);
        $expl = $q['explanations'] ?? null;
        if (is_array($expl) && count($expl) === count($cards)) {
            $text = (string)($expl[$orig] ?? '');
            return $text !== '' ? $text : (string)($q['explanation'] ?? '');
        }
        if ($iscorrect) {
            return (string)($q['explanation'] ?? '');
        }
        return get_string('feedback_incorrectprefix', 'mod_aivideoactivity') . ' ' . self::card_fallback($cards[$orig] ?? []);
    }

    /**
     * Narration text for a card, starting with the verdict word.
     *
     * @param array $q full question data
     * @param int $orig original card index
     * @return string
     */
    public static function card_voice_text(array $q, int $orig): string {
        $cards = array_values($q['cards'] ?? []);
        $iscorrect = $orig === self::correct_index($q, count($cards));
        $text = trim(self::card_explanation($q, $orig, $iscorrect));
        $correct = get_string('feedback_correctprefix', 'mod_aivideoactivity');
        $incorrect = get_string('feedback_incorrectprefix', 'mod_aivideoactivity');
        if ($text === '') {
            return $iscorrect ? $correct : $incorrect;
        }
        if (preg_match('/^(correct|incorrect)/i', $text)) {
            return $text;
        }
        return ($iscorrect ? $correct : $incorrect) . ' ' . $text;
    }

    /**
     * Generic wrong-card explanation built from the card's label.
     *
     * @param array $card card data
     * @return string
     */
    protected static function card_fallback($card): string {
        $label = is_array($card) && !empty($card['label']) ? trim((string)$card['label'])
            : get_string('feedback_thatoption', 'mod_aivideoactivity');
        return get_string('feedback_cardwrong', 'mod_aivideoactivity', $label);
    }

    /**
     * Read a stored true/false value.
     *
     * @param mixed $v value
     * @return bool
     */
    protected static function truthy($v): bool {
        if (is_string($v)) {
            return in_array(strtolower(trim($v)), ['true', '1', 'yes'], true);
        }
        return (bool)$v;
    }

    /**
     * Count the marked answers of an attempt.
     *
     * @param array $answers decoded attempt answers
     * @return int[] [correct, answered]
     */
    public static function counts(array $answers): array {
        $correct = 0;
        $answered = 0;
        foreach ($answers as $ans) {
            if (is_array($ans) && array_key_exists('iscorrect', $ans)) {
                $answered++;
                if (!empty($ans['iscorrect'])) {
                    $correct++;
                }
            }
        }
        return [$correct, $answered];
    }
}
