<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Domain\NoticeKind;
use App\Models\Notice;
use App\Services\Notices\NoticeService;
use App\Services\Shift\ShiftBoardService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Avisos da noite. O texto não fica guardado: é montado na hora em que alguém abre.
 */
final class Notices extends Component
{
    use ReportsOutcome;

    private const int PAGE = 15;

    private const array STATUSES = ['failed' => 'Falhou', 'pending' => 'Tentando enviar', 'sent' => 'Enviado', 'link_only' => 'Só link'];

    public string $status = '';

    public ?int $openId = null;

    public bool $isShowingAll = false;

    public function filter(string $status): void
    {
        $this->reset('openId', 'isShowingAll', 'notice', 'problem');
        $this->status = $status;
    }

    public function toggle(int $noticeId): void
    {
        $this->openId = $this->openId === $noticeId ? null : $noticeId;
    }

    public function showAll(): void
    {
        $this->isShowingAll = true;
    }

    public function resend(int $noticeId, NoticeService $noticeService): void
    {
        $this->reset('notice', 'problem');
        if ($noticeService->resend($noticeId)) {
            $this->notice = 'Aviso enviado de novo.';

            return;
        }

        $status = Notice::query()->whereKey($noticeId)->value('status');
        $this->problem = $status === 'pending'
            ? 'O e-mail não saiu. O sistema tenta de novo sozinho em 1 min.'
            : 'Este aviso não vale mais: a reserva ou a fila já mudou.';
    }

    /**
     * @return array{subject: string, text: string}|null
     */
    private function message(NoticeService $noticeService): ?array
    {
        $notice = Notice::query()->with(['reservation', 'waitlistEntry'])->find($this->openId);
        if (is_null($notice)) {
            return null;
        }

        $mailable = $noticeService->mailable($notice);
        $text = mb_trim($mailable->render());

        return ['subject' => (string) $mailable->subject, 'text' => $text];
    }

    public function render(ShiftBoardService $shiftBoardService, NoticeService $noticeService): View
    {
        $report = $shiftBoardService->report();
        $all = $report['notices'] ?? [];
        $chosen = array_values(array_filter($all, fn (array $notice): bool => $this->status === '' || $notice['status'] === $this->status));
        $shown = $this->isShowingAll ? $chosen : array_slice($chosen, 0, self::PAGE);
        $owners = Notice::query()->with(['reservation', 'waitlistEntry'])->whereKey(array_column($shown, 'id'))->get()->keyBy('id');

        $rows = [];
        foreach ($shown as $notice) {
            $guest = $owners[$notice['id']]->reservation ?? $owners[$notice['id']]->waitlistEntry ?? null;
            $rows[] = [
                'id' => $notice['id'],
                'kind' => match (NoticeKind::from($notice['kind'])) {
                    NoticeKind::ReservationConfirmed => 'Reserva confirmada',
                    NoticeKind::ReservationCancelled => 'Reserva cancelada',
                    NoticeKind::WaitlistJoined => 'Entrou na fila',
                    NoticeKind::WaitlistCalled => 'Mesa pronta',
                },
                'name' => $guest->guest_name ?? 'Grupo sem nome',
                'recipient' => $guest->guest_email ?? 'Sem e-mail. O grupo acompanha pelo link.',
                'status' => $notice['status'],
                'statusLabel' => self::STATUSES[$notice['status']],
                'detail' => match (true) {
                    $notice['last_error'] === 'Outdated' => 'Deixou de valer antes de sair.',
                    $notice['status'] === 'failed' => "O servidor de e-mail recusou {$notice['attempts']} vezes.",
                    $notice['status'] === 'pending' && $notice['attempts'] > 0 => "Tentativa {$notice['attempts']} de 5 falhou.",
                    default => null,
                },
                'canResend' => in_array($notice['status'], ['failed', 'sent'], true),
                'isOpen' => $this->openId === $notice['id'],
            ];
        }

        $counts = array_count_values(array_column($all, 'status'));
        $filters = [['value' => '', 'label' => 'Todos', 'count' => count($all)]];
        $history = [];
        foreach (self::STATUSES as $value => $label) {
            if (isset($counts[$value]) || $this->status === $value) {
                $filters[] = ['value' => $value, 'label' => $label, 'count' => $counts[$value] ?? 0];
            }
            $history[] = mb_strtolower($label).': '.($report['notices_by_status'][$value] ?? 0);
        }

        return view('livewire.staff.notices', [
            'rows' => $rows,
            'filters' => $filters,
            'hidden' => count($chosen) - count($shown),
            'hasNotices' => ! empty($all),
            'history' => implode(', ', $history),
            'message' => is_null($this->openId) ? null : $this->message($noticeService),
        ]);
    }
}
