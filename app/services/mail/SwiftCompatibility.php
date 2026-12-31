<?php
/** Compatibility for the site's existing mail calls, backed by maintained Symfony Mailer. */
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

if (!class_exists('Swift_Message', false)) {
    final class Swift_Message
    {
        private Email $email;
        public function __construct($subject = '') { $this->email = new Email(); $this->setSubject($subject); }
        public static function headerText($text): string {
            if (!is_scalar($text) || preg_match('/[\r\n\x00]/', (string)$text)) throw new InvalidArgumentException('Invalid mail header');
            return (string)$text;
        }
        private static function addresses($values): array {
            if (is_string($values)) $values = [$values];
            if (!is_array($values)) throw new InvalidArgumentException('Invalid mail address');
            $out = [];
            foreach ($values as $key => $value) $out[] = new Address(self::headerText(is_int($key) ? $value : $key), is_int($key) ? '' : self::headerText($value));
            return $out;
        }
        public function setSubject($value): self {$this->email->subject(self::headerText($value)); return $this;}
        public function setFrom($value): self {$this->email->from(...self::addresses($value)); return $this;}
        public function setTo($value): self {$this->email->to(...self::addresses($value)); return $this;}
        public function setCc($value): self {$this->email->cc(...self::addresses($value)); return $this;}
        public function setBcc($value): self {$this->email->bcc(...self::addresses($value)); return $this;}
        public function setReplyTo($value): self {$this->email->replyTo(...self::addresses($value)); return $this;}
        public function setBody($body, $type = 'text/plain', $charset = 'utf-8'): self {
            if ($type === 'text/html') $this->email->html((string)$body, $charset);
            elseif ($type === 'text/plain') $this->email->text((string)$body, $charset);
            else throw new InvalidArgumentException('Unsupported mail body type');
            return $this;
        }
        public function attach(Swift_Attachment $part): self {$this->email->addPart($part->part()); return $this;}
        public function getHeaders() {return $this->email->getHeaders();}
        public function toString(): string {return $this->email->toString();}
        public function message(): Email {return clone $this->email;}
        public function __clone() {$this->email = clone $this->email;}
    }
}
if (!class_exists('Swift_Attachment', false)) {
    final class Swift_Attachment
    {
        private $body;
        private ?string $filename;
        private ?string $type;
        public function __construct($body = '', $filename = null, $type = null) {$this->body=$body; $this->filename=$filename === null ? null : Swift_Message::headerText($filename); $this->type=$type;}
        public static function fromPath($path, $type = null): self {
            if (!is_string($path) || !is_file($path) || !is_readable($path)) throw new InvalidArgumentException('Attachment unavailable');
            $body=file_get_contents($path);
            if ($body === false) throw new RuntimeException('Attachment unavailable');
            return new self($body, basename($path), $type);
        }
        public function setFilename($name): self {$this->filename=Swift_Message::headerText($name);return $this;}
        public function setContentType($type): self {$this->type=Swift_Message::headerText($type);return $this;}
        public function part(): DataPart {return new DataPart($this->body,$this->filename,$this->type);}
    }
}
if (!class_exists('Swift_SmtpTransport', false)) {
    final class Swift_SmtpTransport
    {
        private EsmtpTransport $transport;
        public function __construct($host = 'localhost', $port = 25, $encryption = null) {
            $host=Swift_Message::headerText($host);
            if ($host === '' || preg_match('~[\s/@\\\\]~',$host)) throw new InvalidArgumentException('Invalid SMTP host');
            if (!in_array($encryption,[null,'','ssl','tls'],true)) throw new InvalidArgumentException('Invalid SMTP encryption');
            $this->transport=new EsmtpTransport($host,(int)$port,$encryption === 'ssl');
            if ($encryption === 'tls') $this->transport->setRequireTls(true);
        }
        public function setUsername($value): self {$this->transport->setUsername((string)$value);return $this;}
        public function setPassword($value): self {$this->transport->setPassword((string)$value);return $this;}
        public function transport(): TransportInterface {return $this->transport;}
    }
}
if (!class_exists('Swift_Plugins_AntiFloodPlugin', false)) {
    final class Swift_Plugins_AntiFloodPlugin {
        public int $threshold;
        public int $pause;
        public function __construct($threshold=100,$pause=0) {$this->threshold=max(1,(int)$threshold);$this->pause=max(0,(int)$pause);}
    }
}
if (!class_exists('Swift_Mailer', false)) {
    final class Swift_Mailer
    {
        private TransportInterface $transport;
        private ?Swift_Plugins_AntiFloodPlugin $flood = null;
        private int $sent = 0;
        public function __construct($transport) {$this->transport=$transport instanceof Swift_SmtpTransport ? $transport->transport() : $transport;}
        public function registerPlugin(Swift_Plugins_AntiFloodPlugin $plugin): self {$this->flood=$plugin;return $this;}
        public function send(Swift_Message $message, &$failedRecipients = null): int {
            if ($this->flood && $this->sent > 0 && $this->sent % $this->flood->threshold === 0) {
                if (method_exists($this->transport,'stop')) $this->transport->stop();
                if ($this->flood->pause) sleep($this->flood->pause);
            }
            $email=$message->message();
            (new Mailer($this->transport))->send($email);
            $this->sent++;
            $failedRecipients=[];
            return count($email->getTo())+count($email->getCc())+count($email->getBcc());
        }
    }
}
