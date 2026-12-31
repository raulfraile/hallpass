<?php

declare(strict_types=1);

namespace Hallpass;

/**
 * Something that code does outside of its own memory.
 */
enum Effect: string
{
    case DatabaseRead = 'database.read';
    case DatabaseWrite = 'database.write';
    case DatabaseDelete = 'database.delete';
    /** Creates, changes or removes tables */
    case DatabaseSchema = 'database.schema';
    case Network = 'network';
    case DiskRead = 'disk.read';
    case DiskWrite = 'disk.write';
    case Email = 'email';
    case Message = 'message';
    case Cache = 'cache';
    case Session = 'session';
    case Cookie = 'cookie';
    /** Asks who is logged in, or what they may do */
    case User = 'user';
    /** Changes who is logged in */
    case Login = 'login';
    case Log = 'log';
    case Process = 'process';
    case Clock = 'clock';
    case Random = 'random';
    case Environment = 'environment';
    /** A call that cannot be followed, so it may do anything */
    case Unknown = 'unknown';
}
