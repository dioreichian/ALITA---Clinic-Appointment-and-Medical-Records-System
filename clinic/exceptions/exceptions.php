<?php
declare(strict_types=1);

class ClinicException extends RuntimeException {}
class AuthenticationException extends ClinicException {}
class InvalidTransitionException extends ClinicException {}
class SlotUnavailableException extends ClinicException {}
