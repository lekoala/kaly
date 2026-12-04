<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Core\AbstractController;
use Kaly\Core\Feedback\Flash;
use Kaly\Core\Feedback\Message;
use Kaly\Http\Exception\RedirectException;
use Kaly\I18n\LocalizedTranslator;
use Kaly\I18n\Translator;
use Psr\Http\Message\ServerRequestInterface;

class FeedbackFlowFixture extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private readonly Flash $flash,
        private readonly Translator $translator,
    ) {
        parent::__construct($request);
    }

    public function save(): never
    {
        $this->flash->add($this->ctx()->session(), Message::success('Product saved.'));
        throw new RedirectException('/feedback', 303);
    }

    public function feedback(): string
    {
        $messages = $this->flash->consume($this->ctx()->session());
        if ($messages === []) {
            return 'feedback:none';
        }

        $i18n = new LocalizedTranslator($this->translator, $this->ctx()->locale());
        return 'feedback:'
        . implode('|', array_map(
            static fn(Message $message): string => $message->type->value . ':' . $message->translate($i18n),
            $messages,
        ));
    }
}
