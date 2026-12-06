<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;

/**
 * Draws a workflow version as an SVG flow chart, with no JavaScript: the stages in "sort" order as boxes in rows
 * (end stages rounded), every route as a labelled arrow, routes that go back to an earlier stage dashed.
 */
final class WorkflowChart
{
    private const COLUMNS = 4;

    private const WIDTH = 200;

    private const HEIGHT = 62;

    private const GAP_X = 96;

    private const GAP_Y = 104;

    private const MARGIN = 40;

    /** @var array<string, array{fill: string, stroke: string, text: string}> */
    private const TONES = [
        WorkflowStage::KIND_START => ['fill' => '#dbeafe', 'stroke' => '#1e3a8a', 'text' => '#172554'],
        WorkflowStage::KIND_WORK => ['fill' => '#ffffff', 'stroke' => '#1e3a8a', 'text' => '#0f172a'],
        WorkflowStage::KIND_SYSTEM => ['fill' => '#f1f5f9', 'stroke' => '#475569', 'text' => '#0f172a'],
        'completed' => ['fill' => '#dcfce7', 'stroke' => '#166534', 'text' => '#14532d'],
        'declined' => ['fill' => '#fee2e2', 'stroke' => '#991b1b', 'text' => '#7f1d1d'],
    ];

    public function svg(WorkflowVersion $version): string
    {
        $stages = $version->stages()->orderBy('sort')->orderBy('id')->get()->values();
        $transitions = $version->transitions()->orderBy('priority')->get();

        $positions = [];
        foreach ($stages as $index => $stage) {
            $positions[$stage->id] = [
                'x' => self::MARGIN + ($index % self::COLUMNS) * (self::WIDTH + self::GAP_X),
                'y' => self::MARGIN + intdiv($index, self::COLUMNS) * (self::HEIGHT + self::GAP_Y),
                'order' => $index,
            ];
        }

        $columns = min(self::COLUMNS, max(1, $stages->count()));
        $rows = max(1, (int) ceil($stages->count() / self::COLUMNS));
        $width = self::MARGIN * 2 + $columns * self::WIDTH + ($columns - 1) * self::GAP_X;
        $height = self::MARGIN * 2 + $rows * self::HEIGHT + ($rows - 1) * self::GAP_Y;

        $edges = $this->edges($transitions, $positions);
        $boxes = $stages->map(fn (WorkflowStage $stage) => $this->box($stage, $positions[$stage->id]))->implode("\n");

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {$width} {$height}" width="100%" role="img" aria-label="Flow chart of version {$version->number}" data-workflow-chart style="max-width: {$width}px; font-family: Arial, Helvetica, sans-serif;">
<defs>
<marker id="wf-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M 0 0 L 10 5 L 0 10 z" fill="#334155"/></marker>
<marker id="wf-arrow-back" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M 0 0 L 10 5 L 0 10 z" fill="#b45309"/></marker>
</defs>
<g data-chart-edges>
{$edges}
</g>
<g data-chart-stages>
{$boxes}
</g>
</svg>
SVG;
    }

    /**
     * @param  array{x: int, y: int, order: int}  $at
     */
    private function box(WorkflowStage $stage, array $at): string
    {
        $tone = self::TONES[$stage->isTerminal() ? ($stage->terminal_outcome ?? 'completed') : $stage->kind] ?? self::TONES[WorkflowStage::KIND_WORK];
        $radius = $stage->isTerminal() ? 28 : 8;
        $cx = $at['x'] + self::WIDTH / 2;
        $name = $this->e($stage->name);
        $meta = $this->e($stage->isTerminal() ? 'End: '.$stage->terminal_outcome : ($stage->isSystem() ? 'System' : $this->scopeLabel($stage)));
        $dash = $stage->kind === WorkflowStage::KIND_START ? ' stroke-width="2.5"' : ' stroke-width="1.5"';

        return <<<SVG
<g data-chart-stage="{$this->e($stage->key)}"><title>{$name} ({$this->e($stage->key)})</title>
<rect x="{$at['x']}" y="{$at['y']}" width="{$this->w()}" height="{$this->h()}" rx="{$radius}" fill="{$tone['fill']}" stroke="{$tone['stroke']}"{$dash}/>
<text x="{$cx}" y="{$this->y($at['y'], 26)}" text-anchor="middle" font-size="14" font-weight="700" fill="{$tone['text']}">{$name}</text>
<text x="{$cx}" y="{$this->y($at['y'], 46)}" text-anchor="middle" font-size="11" fill="#475569">{$meta}</text>
</g>
SVG;
    }

    /**
     * One arrow per pair of stages, labelled with every action between them.
     *
     * @param  Collection<int, WorkflowTransition>  $transitions
     * @param  array<int, array{x: int, y: int, order: int}>  $positions
     */
    private function edges(Collection $transitions, array $positions): string
    {
        $out = [];
        foreach ($transitions->groupBy(fn (WorkflowTransition $t) => $t->from_stage_id.'-'.$t->to_stage_id) as $group) {
            /** @var WorkflowTransition $first */
            $first = $group->first();
            $from = $positions[$first->from_stage_id] ?? null;
            $to = $positions[$first->to_stage_id] ?? null;
            if ($from === null || $to === null) {
                continue;
            }

            $label = $this->e($group->map(fn (WorkflowTransition $t) => $t->label.(empty($t->condition) ? '' : ' (if…)'))->unique()->implode(' / '));
            $back = $to['order'] < $from['order'];
            $stroke = $back ? '#b45309' : '#334155';
            $marker = $back ? 'wf-arrow-back' : 'wf-arrow';
            $dash = $back ? ' stroke-dasharray="6 4"' : '';

            if ($first->from_stage_id === $first->to_stage_id) {
                $x = $from['x'] + self::WIDTH - 30;
                $y = $from['y'];
                $out[] = "<g data-chart-edge><path d=\"M {$x} {$y} C ".($x - 10).' '.($y - 40).' '.($x + 40).' '.($y - 40).' '.($x + 20)." {$y}\" fill=\"none\" stroke=\"{$stroke}\" stroke-width=\"1.4\"{$dash} marker-end=\"url(#{$marker})\"/>"
                    .$this->label($x + 10, $y - 34, $label, $stroke).'</g>';

                continue;
            }

            [$x1, $y1] = $this->edgePoint($from, $to);
            [$x2, $y2] = $this->edgePoint($to, $from);
            // Bend each arrow a little (back routes the other way) so a route and its way back do not overlap.
            $dx = $x2 - $x1;
            $dy = $y2 - $y1;
            $length = max(1.0, sqrt($dx * $dx + $dy * $dy));
            $bend = $back ? 46 : 18;
            $qx = round(($x1 + $x2) / 2 - $dy / $length * $bend, 1);
            $qy = round(($y1 + $y2) / 2 + $dx / $length * $bend, 1);
            $lx = round(($x1 + 2 * $qx + $x2) / 4, 1);
            $ly = round(($y1 + 2 * $qy + $y2) / 4, 1);

            $out[] = "<g data-chart-edge><path d=\"M {$x1} {$y1} Q {$qx} {$qy} {$x2} {$y2}\" fill=\"none\" stroke=\"{$stroke}\" stroke-width=\"1.4\"{$dash} marker-end=\"url(#{$marker})\"/>"
                .$this->label($lx, $ly, $label, $stroke).'</g>';
        }

        return implode("\n", $out);
    }

    private function label(float $x, float $y, string $text, string $color): string
    {
        return "<text x=\"{$x}\" y=\"{$y}\" text-anchor=\"middle\" font-size=\"10.5\" fill=\"{$color}\" stroke=\"#ffffff\" stroke-width=\"3\" paint-order=\"stroke\">{$text}</text>";
    }

    /**
     * Where the line from the centre of one box towards another leaves the first box.
     *
     * @param  array{x: int, y: int, order: int}  $box
     * @param  array{x: int, y: int, order: int}  $towards
     * @return array{0: float, 1: float}
     */
    private function edgePoint(array $box, array $towards): array
    {
        $cx = $box['x'] + self::WIDTH / 2;
        $cy = $box['y'] + self::HEIGHT / 2;
        $dx = ($towards['x'] + self::WIDTH / 2) - $cx;
        $dy = ($towards['y'] + self::HEIGHT / 2) - $cy;
        if ($dx == 0 && $dy == 0) {
            return [$cx, $cy];
        }

        $scale = min(
            $dx == 0 ? INF : (self::WIDTH / 2 + 4) / abs($dx),
            $dy == 0 ? INF : (self::HEIGHT / 2 + 4) / abs($dy),
        );

        return [round($cx + $dx * $scale, 1), round($cy + $dy * $scale, 1)];
    }

    private function scopeLabel(WorkflowStage $stage): string
    {
        return match (true) {
            $stage->scope === 'own_branch' => 'Branch',
            $stage->scope === 'region_desk' => 'Region desk'.($stage->needsPick() ? ' · pick' : ''),
            $stage->namedQueue() !== null => 'Queue '.$stage->namedQueue().($stage->needsPick() ? ' · pick' : ''),
            default => 'Anyone with the permission',
        };
    }

    private function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function w(): int
    {
        return self::WIDTH;
    }

    private function h(): int
    {
        return self::HEIGHT;
    }

    private function y(int $top, int $offset): int
    {
        return $top + $offset;
    }
}
