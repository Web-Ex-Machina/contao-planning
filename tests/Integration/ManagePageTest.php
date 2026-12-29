<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use Symfony\Component\HttpFoundation\Request;
use WEM\PlanningBundle\Booking\Actor;
use WEM\PlanningBundle\Booking\BookingRequest;
use WEM\PlanningBundle\Front\ManagePage;
use WEM\PlanningBundle\Front\PageView;

class ManagePageTest extends DatabaseTestCase
{
    private IntegrationServices $s;

    private int $planning;

    private int $resource;

    private int $type;

    private int $id;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = new IntegrationServices(self::$db);
        $this->planning = $this->planning(['changeUntil' => 24]);
        $this->resource = $this->resource([$this->planning]);
        $this->type = $this->type($this->planning, [$this->resource], ['autoConfirm' => 1]);
        $this->hours($this->resource, 1, 540, 600);
        $result = $this->s->bookingService->book(new BookingRequest($this->planning, $this->type, $this->resource, self::dt('2026-03-09 09:00'), 'Ada', 'Lovelace', 'ada@example.com', '', ''), self::dt('2026-03-02 08:00'));
        $this->id = $result['id'];
        $this->token = $result['token'];
    }

    public function testValidTokenShowsSummary(): void
    {
        $view = $this->handle($this->get());

        $this->assertSame('summary', $view->step);
        $this->assertSame(200, $view->status);
        $this->assertSame(['type' => 'Haircut', 'resource' => 'Marie', 'date' => '2026-03-09', 'time' => '09:00', 'status' => 'confirmed'], $view->data['summary']);
        $this->assertTrue($view->data['canChange']);
        $this->assertSame('?booking='.$this->token.'&move=1', $view->data['moveUrl']);
        $this->assertSame('?booking='.$this->token.'&confirm=cancel', $view->data['cancelUrl']);
    }

    public function testUnknownTokenIs404(): void
    {
        $this->assertInvalid($this->handle(Request::create('/manage?booking=nope')));
        $this->assertInvalid($this->handle(Request::create('/manage')));
        $this->assertInvalid($this->handle(Request::create('/manage', 'GET', ['booking' => ['x']])));
    }

    public function testCancelledTokenIs404(): void
    {
        $this->s->bookingService->cancel($this->id, Actor::Staff, self::dt('2026-03-02 08:00'));

        $this->assertInvalid($this->handle($this->get()));
    }

    public function testStartedBookingTokenIs404(): void
    {
        $this->assertInvalid($this->handle($this->get(), self::dt('2026-03-09 09:00')));
    }

    public function testCancelFlow(): void
    {
        $this->assertSame('cancel_confirm', $this->handle($this->get(['confirm' => 'cancel']))->step);

        $view = $this->handle($this->post(['action' => 'cancel']));

        $this->assertSame('cancelled', $view->step);
        $this->assertSame('cancelled', self::$db->fetchOne('SELECT status FROM tl_wem_planning_booking WHERE id = ?', [$this->id]));
        $this->assertInvalid($this->handle($this->get()));
    }

    public function testMoveFlow(): void
    {
        $day = $this->handle($this->get(['move' => '1']));
        $this->assertSame('move_day', $day->step);
        $this->assertSame(3, $day->data['week']['days'][0]['slots']);
        $this->assertSame('?booking='.$this->token.'&move=1&day=2026-03-02', $day->data['week']['days'][0]['url']);

        $slots = $this->handle($this->get(['move' => '1', 'day' => '2026-03-09']));
        $this->assertSame('move_slot', $slots->step);
        $this->assertSame(['09:00', '09:15', '09:30'], array_column($slots->data['slots'], 'time'));

        $confirm = $this->handle($this->get(['move' => '1', 'day' => '2026-03-09', 'slot' => '2026-03-09T09:30']));
        $this->assertSame('move_confirm', $confirm->step);

        $done = $this->handle($this->post(['action' => 'move', 'slot' => '2026-03-09T09:30']));
        $this->assertSame('?booking='.$this->token.'&moved=1', $done->redirect);
        $this->assertSame(self::ts('2026-03-09 09:30'), (int) self::$db->fetchOne('SELECT start FROM tl_wem_planning_booking WHERE id = ?', [$this->id]));

        $after = $this->handle($this->get(['moved' => '1']));
        $this->assertSame('summary', $after->step);
        $this->assertSame('moved', $after->data['message']);
    }

    public function testMoveToSlotNotOfferedShowsError(): void
    {
        $view = $this->handle($this->post(['action' => 'move', 'slot' => '2026-03-09T09:07']));

        $this->assertSame('move_slot', $view->step);
        $this->assertSame('slot_taken', $view->data['error']);
    }

    public function testButtonsHiddenInsideChangeUntil(): void
    {
        $late = self::dt('2026-03-08 10:00');
        $view = $this->handle($this->get(), $late);

        $this->assertSame('summary', $view->step);
        $this->assertFalse($view->data['canChange']);
        $this->assertSame('summary', $this->handle($this->get(['move' => '1']), $late)->step);

        $post = $this->handle($this->post(['action' => 'cancel']), $late);
        $this->assertSame('too_late', $post->data['error']);
        $this->assertSame('confirmed', self::$db->fetchOne('SELECT status FROM tl_wem_planning_booking WHERE id = ?', [$this->id]));
    }

    private function assertInvalid(PageView $view): void
    {
        $this->assertSame('invalid', $view->step);
        $this->assertSame(404, $view->status);
        $this->assertSame([], $view->data);
    }

    /**
     * @param array<string, string> $query
     */
    private function get(array $query = []): Request
    {
        return Request::create('/manage', 'GET', ['booking' => $this->token] + $query);
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(array $fields): Request
    {
        return Request::create('/manage?booking='.$this->token, 'POST', ['FORM_SUBMIT' => ManagePage::FORM_ID] + $fields);
    }

    private function handle(Request $request, \DateTimeImmutable|null $now = null): PageView
    {
        return (new ManagePage($this->s->plannings, $this->s->resources, $this->s->bookings, $this->s->slotBrowser, $this->s->bookingService, $this->s->tokens, $this->s->timeZone))
            ->handle($request, $now ?? self::dt('2026-03-02 08:00'))
        ;
    }
}
