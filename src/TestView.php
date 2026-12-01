<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Directory\StaffMember;
use SchoolOs\ModuleApi\Rooms\Room;
use SchoolOs\ModuleApi\Rooms\Rooms;
use SchoolOs\ModuleApi\View\LocationPicker;
use SchoolOs\ModuleApi\View\Templates;
use SchoolOs\ModuleApi\View\View;

/**
 * The template helper of the tests, and a template rendered with it as the host would (variables and `$view`); the
 * templates port too ({@see Templates}). The room picker lists the rooms of `$rooms` ({@see FakeRooms}).
 */
final class TestView implements View, Templates
{
    public function __construct(private readonly ?Rooms $rooms = null)
    {
    }

    public function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    public function asset(string $file): string
    {
        return '/assets/modules/test/'.ltrim($file, '/');
    }

    public function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="test">';
    }

    public function icon(string $name, string $class = ''): string
    {
        return '<svg class="icon'.($class === '' ? '' : ' '.$this->e($class)).'" data-icon="'.$this->e($name).'"></svg>';
    }

    public function text(string $text): string
    {
        return nl2br($this->e($text), false);
    }

    public function line(string $text): string
    {
        return $this->e($text);
    }

    /** The template's paragraphs, its values filled in escaped (no Markdown: a test reads the text). */
    public function template(string $template, array $values = []): string
    {
        $text = (string) preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', static fn (array $m): string => $values[$m[1]] ?? $m[0], $template);
        return implode('', array_map(fn (string $p): string => '<p>'.nl2br($this->e($p), false).'</p>',
            array_values(array_filter(preg_split('/\n{2,}/', $text) ?: [], static fn (string $p): bool => trim($p) !== ''))));
    }

    public function heading(string $title): string
    {
        return '<h1>'.$this->e($title).'</h1>';
    }

    /** @param list<StaffMember> $users */
    public function userPicker(string $name, array $users, array $selected): string
    {
        $html = '';
        foreach ($users as $user) {
            $html .= '<label><input type="checkbox" name="'.$this->e($name).'[]" value="'.$user->id.'"'
                .(in_array($user->id, $selected, true) ? ' checked' : '').'> '.$this->e($user->name).'</label>';
        }
        return '<div data-picker="'.$this->e($name).'">'.$html.'</div>';
    }

    /**
     * A select of the rooms, `<option value="__uj">` and the `<name>_uj` field for a new room's name as the host's picker
     * sends them ({@see FakeRooms::picked()}).
     */
    public function roomPicker(string $name, string $id, string $value, bool $disabled = false, string $label = 'Terem', bool $allowNew = true): string
    {
        $names = array_map(static fn (Room $room): string => $room->name, $this->rooms?->all() ?? []);
        $options = '<option value="">— nincs még terem —</option>';
        foreach ($value !== '' && !in_array($value, $names, true) ? [$value, ...$names] : $names as $room) {
            $options .= '<option value="'.$this->e($room).'"'.($room === $value ? ' selected' : '').'>'.$this->e($room).'</option>';
        }
        $off = $disabled ? ' disabled' : '';
        return '<div class="room-picker">'.($label === '' ? '' : '<label for="'.$this->e($id).'">'.$this->e($label).'</label>')
            .'<select id="'.$this->e($id).'" name="'.$this->e($name).'"'.$off.'>'.$options
            .($allowNew ? '<option value="'.Rooms::NEW.'">Új terem…</option></select><input type="text" name="'.$this->e($name).'_uj"'.$off.'>' : '</select>')
            .'</div>';
    }

    /**
     * The place picker's fields as the host's picker sends them: `helyszin_mod` (the kinds as radios), `teremid` (only the
     * picked room) and the text field.
     */
    public function locationPicker(LocationPicker $picker): string
    {
        $off = $picker->disabled ? ' disabled' : '';
        $html = '';
        foreach ($picker->modes as $mode) {
            if ($mode === LocationPicker::REQUEST && !$picker->requests && $picker->mode !== LocationPicker::REQUEST) {
                continue;
            }
            $html .= '<label><input type="radio" name="helyszin_mod" value="'.$this->e($mode).'"'.($mode === $picker->mode ? ' checked' : '').$off.'> '
                .$this->e($picker->labels[$mode] ?? $mode).'</label>';
        }
        $html .= '<select name="teremid"'.$off.'><option value="">—</option>'
            .($picker->roomId === null ? '' : '<option value="'.$picker->roomId.'" selected>'.$picker->roomId.'</option>').'</select>';
        $html .= '<input type="text" name="'.$this->e($picker->textName).'" maxlength="'.$picker->textMax.'" value="'.$this->e($picker->text).'"'.$off.'>';
        return '<fieldset data-location-picker="'.$this->e($picker->id).'">'.$html.'</fieldset>';
    }

    public function themeAttributes(): string
    {
        return 'data-theme="test" data-mode="light"';
    }

    public function themeHead(): string
    {
        return '<meta name="color-scheme" content="light dark">';
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = []): string
    {
        $render = static function (string $__template, array $__data, View $view): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                include $__template;
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        return $render($template, $data, $this);
    }
}
