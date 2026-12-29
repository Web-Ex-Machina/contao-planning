<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use Symfony\Component\HttpFoundation\Request;
use WEM\PlanningBundle\Front\BookingFlow;
use WEM\PlanningBundle\Front\BookingPage;
use WEM\PlanningBundle\Front\PageView;

class BookingPageTest extends DatabaseTestCase
{
    private int $planning;

    private int $resource;

    private int $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->planning = $this->planning(['maxAhead' => 14]);
        $this->resource = $this->resource([$this->planning]);
        $this->type = $this->type($this->planning, [$this->resource]);
        $this->hours($this->resource, 1, 540, 600);
        $this->hours($this->resource, 3, 840, 900);
    }

    public function testUnpublishedPlanningUnavailable(): void
    {
        self::$db->update('tl_wem_planning', ['published' => 0], ['id' => $this->planning]);

        $this->assertSame('unavailable', $this->handle(Request::create('/book'))->step);
    }

    public function testDayStepListsDaysWithSlots(): void
    {
        $view = $this->handle(Request::create('/book'));

        $this->assertSame('day', $view->step);
        $days = $view->data['week']['days'];
        $this->assertCount(7, $days);
        $this->assertSame('2026-03-02', $days[0]['date']);
        $this->assertSame(3, $days[0]['slots']);
        $this->assertSame('?day=2026-03-02', $days[0]['url']);
        $this->assertNull($days[1]['url']);
        $this->assertSame(3, $days[2]['slots']);
        $this->assertNull($view->data['week']['prevUrl']);
        $this->assertSame('?week=2026-W11', $view->data['week']['nextUrl']);
    }

    public function testWeekNavigationBoundedByMaxAhead(): void
    {
        $view = $this->handle(Request::create('/book?week=2026-W12'));

        $this->assertSame('?week=2026-W11', $view->data['week']['prevUrl']);
        $this->assertNull($view->data['week']['nextUrl']);
    }

    public function testSlotStepListsTimes(): void
    {
        $view = $this->handle(Request::create('/book?day=2026-03-02'));

        $this->assertSame('slot', $view->step);
        $this->assertSame(['09:00', '09:15', '09:30'], array_column($view->data['slots'], 'time'));
        $this->assertSame('?day=2026-03-02&slot=2026-03-02T09%3A15', $view->data['slots'][1]['url']);
    }

    public function testFormStepWithOfferedSlot(): void
    {
        $view = $this->handle(Request::create('/book?day=2026-03-02&slot=2026-03-02T09:15'));

        $this->assertSame('form', $view->step);
        $this->assertSame('09:15', $view->data['summary']['time']);
    }

    public function testFormStepWithSlotNotOfferedFallsBackToSlots(): void
    {
        $view = $this->handle(Request::create('/book?day=2026-03-02&slot=2026-03-02T09:07'));

        $this->assertSame('slot', $view->step);
        $this->assertSame('slot_taken', $view->data['error']);
    }

    public function testPostWithForgedStartShowsError(): void
    {
        $view = $this->handle($this->post('2026-03-02T09:07'));

        $this->assertSame('slot', $view->step);
        $this->assertSame('slot_taken', $view->data['error']);
        $this->assertSame(0, (int) self::$db->fetchOne('SELECT COUNT(*) FROM tl_wem_planning_booking'));
    }

    public function testPostWithoutConsentShowsError(): void
    {
        $view = $this->handle($this->post('2026-03-02T09:15', ['consent' => null, 'email' => 'nope']));

        $this->assertSame('form', $view->step);
        $this->assertArrayHasKey('consent', $view->data['errors']);
        $this->assertArrayHasKey('email', $view->data['errors']);
        $this->assertSame('nope', $view->data['values']['email']);
        $this->assertSame(0, (int) self::$db->fetchOne('SELECT COUNT(*) FROM tl_wem_planning_booking'));
    }

    public function testSuccessRedirectsToDone(): void
    {
        $view = $this->handle($this->post('2026-03-02T09:15'));
        $id = (int) self::$db->fetchOne('SELECT id FROM tl_wem_planning_booking');

        $this->assertNotNull($view->redirect);
        $this->assertStringStartsWith('?done='.$id.'&k=', $view->redirect);

        parse_str(substr($view->redirect, 1), $query);
        $done = $this->handle(Request::create('/book', 'GET', $query));
        $this->assertSame('done', $done->step);
        $this->assertSame('09:15', $done->data['summary']['time']);
        $this->assertSame('pending', $done->data['summary']['status']);
    }

    public function testDoneWithWrongKeyIsIgnored(): void
    {
        $id = $this->booking($this->planning, $this->type, $this->resource, '2026-03-02 09:00');

        $this->assertSame('day', $this->handle(Request::create('/book?done='.$id.'&k=wrong'))->step);
    }

    /**
     * @param array<string, string|null> $override
     */
    private function post(string $slot, array $override = []): Request
    {
        $fields = array_filter($override + ['FORM_SUBMIT' => 'wem_planning_booking', 'firstname' => 'Ada', 'lastname' => 'Lovelace', 'email' => 'ada@example.com', 'phone' => '', 'message' => '', 'consent' => '1'], static fn ($v): bool => null !== $v);

        return Request::create('/book?day='.substr($slot, 0, 10).'&slot='.urlencode($slot), 'POST', $fields);
    }

    private function handle(Request $request): PageView
    {
        $s = new IntegrationServices(self::$db);
        $page = new BookingPage($s->plannings, $s->resources, $s->bookings, $s->loader, $s->calculator, $s->bookingService, $s->tokens, $s->timeZone, new BookingFlow());

        return $page->handle($request, $this->planning, null, self::dt('2026-03-02 08:00'));
    }
}
