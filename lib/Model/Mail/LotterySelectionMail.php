<?php

declare(strict_types=1);

namespace OCA\Agora\Model\Mail;

use OCA\Agora\Db\LotterySelection;
use OCA\Agora\Db\Participation;
use OCA\Agora\Db\InquiryMapper;

class LotterySelectionMail extends BaseMail
{
    public function __construct(
        private string $recipientId,
        private LotterySelection $selection,
        private Participation $participation,
        private InquiryMapper $inquiryMapper,
    ) {
        parent::__construct();
        $this->recipientId = $recipientId;
        $this->selection = $selection;
    }

    public function send(): void
    {
        $inquiry = $this->inquiryMapper->get($this->participation->getTargetId(), withRoles: false);

        $this->setSubject($this->trans->t('You have been selected for "%s"', [$inquiry->getTitle()]));
        $this->setTo($this->recipientId);
        $this->setTemplate(
            'lottery_selection',
            [
                'inquiry'     => $inquiry,
                'selection'   => $this->selection,
                'expiresAt'   => $this->selection->getExpiresAt(),
                'acceptUrl'   => $this->urlGenerator->linkToRouteAbsolute(
                    'agora.lottery.accept',
                    ['selectionId' => $this->selection->getId()]
                ),
                'declineUrl'  => $this->urlGenerator->linkToRouteAbsolute(
                    'agora.lottery.decline',
                    ['selectionId' => $this->selection->getId()]
                ),
            ]
        );
        parent::send();
    }
}
