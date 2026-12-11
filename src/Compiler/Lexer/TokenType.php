<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Lexer;

enum TokenType: string
{
    case OpenTag = 'open-tag';
    case CloseTag = 'close-tag';
    case Identifier = 'identifier';
    case Variable = 'variable';
    case Integer = 'integer';
    case Float = 'float-literal';
    case String = 'string-literal';
    case InterpolatedString = 'interpolated-string';

    case True = 'true';
    case False = 'false';
    case Null = 'null';

    case Function = 'function';
    case NamespaceKeyword = 'namespace';
    case FnKeyword = 'fn';
    case UseKeyword = 'use';
    case ClassKeyword = 'class';
    case InterfaceKeyword = 'interface';
    case TraitKeyword = 'trait';
    case EnumKeyword = 'enum';
    case AbstractKeyword = 'abstract';
    case FinalKeyword = 'final';
    case ReadonlyKeyword = 'readonly';
    case ImplementsKeyword = 'implements';
    case ExtendsKeyword = 'extends';
    case ParentKeyword = 'parent';
    case StaticKeyword = 'static';
    case NewKeyword = 'new';
    case PublicKeyword = 'public';
    case PrivateKeyword = 'private';
    case ProtectedKeyword = 'protected';
    case Return = 'return';
    case Echo = 'echo';
    case If = 'if';
    case ElseIf = 'elseif';
    case Else = 'else';
    case While = 'while';
    case For = 'for';
    case ForEach = 'foreach';
    case Switch = 'switch';
    case Case = 'case';
    case Default = 'default';
    case Break = 'break';
    case Continue = 'continue';
    case Match = 'match';
    case Try = 'try';
    case Catch = 'catch';
    case Throw = 'throw';
    case Finally = 'finally';
    case As = 'as';
    case RequireKeyword = 'require';
    case IncludeKeyword = 'include';
    case Declare = 'declare';

    case InstanceofKeyword = 'instanceof';
    case CloneKeyword = 'clone';
    case IntType = 'int';
    case FloatType = 'float';
    case BoolType = 'bool';
    case StringType = 'string';
    case VoidType = 'void';

    case Plus = 'plus';
    case Minus = 'minus';
    case Star = 'star';
    case Slash = 'slash';
    case Percent = 'percent';
    case Dot = 'dot';

    case Assign = 'assign';
    case PlusPlus = 'plus-plus';
    case MinusMinus = 'minus-minus';
    case PlusAssign = 'plus-assign';
    case MinusAssign = 'minus-assign';
    case StarAssign = 'star-assign';
    case SlashAssign = 'slash-assign';
    case PercentAssign = 'percent-assign';
    case DotAssign = 'dot-assign';
    case Ampersand = 'ampersand';
    case Pipe = 'pipe';
    case Question = 'question';
    case Coalesce = 'coalesce';
    case CoalesceAssign = 'coalesce-assign';
    case Backslash = 'backslash';
    case Equal = 'equal';
    case NotEqual = 'not-equal';
    case Identical = 'identical';
    case NotIdentical = 'not-identical';

    case Less = 'less';
    case LessEqual = 'less-equal';
    case Greater = 'greater';
    case GreaterEqual = 'greater-equal';

    case AndAnd = 'and-and';
    case OrOr = 'or-or';
    case Bang = 'bang';

    case LeftParen = 'left-paren';
    case RightParen = 'right-paren';
    case LeftBrace = 'left-brace';
    case RightBrace = 'right-brace';
    case LeftBracket = 'left-bracket';
    case RightBracket = 'right-bracket';
    case Comma = 'comma';
    case Semicolon = 'semicolon';
    case Colon = 'colon';
    case DoubleColon = 'double-colon';
    case Arrow = 'arrow';
    case ObjectArrow = 'object-arrow';
    case NullsafeArrow = 'nullsafe-arrow';

    case Eof = 'eof';
}
