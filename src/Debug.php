<?php

declare(strict_types=1);

namespace Rtcleaner;

use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rpc\RpcException;

/**
 * What rtorrent knows about a torrent and its files.
 */
final readonly class Debug
{
    /**
     * Getters only: d.resume, d.save_full_session and d.save_resume were listed here, and
     * running debug resumed a stopped torrent and rewrote its session files.
     */
    private const array DOWNLOAD_COMMANDS = [
        'd.accepting_seeders',
        'd.base_filename',
        'd.base_path',
        'd.bitfield',
        'd.bytes_done',
        'd.chunk_size',
        'd.chunks_hashed',
        'd.chunks_seen',
        'd.complete',
        'd.completed_bytes',
        'd.completed_chunks',
        'd.connection_current',
        'd.connection_leech',
        'd.connection_seed',
        'd.creation_date',
        'd.custom1',
        'd.custom2',
        'd.custom3',
        'd.custom4',
        'd.custom5',
        'd.directory',
        'd.directory_base',
        'd.down.choke_heuristics',
        'd.down.rate',
        'd.down.total',
        'd.downloads_max',
        'd.downloads_min',
        'd.free_diskspace',
        'd.group',
        'd.group.name',
        'd.hashing',
        'd.hashing_failed',
        'd.ignore_commands',
        'd.incomplete',
        'd.is_active',
        'd.is_hash_checked',
        'd.is_hash_checking',
        'd.is_meta',
        'd.is_multi_file',
        'd.is_not_partially_done',
        'd.is_open',
        'd.is_partially_done',
        'd.is_pex_active',
        'd.is_private',
        'd.left_bytes',
        'd.load_date',
        'd.local_id',
        'd.local_id_html',
        'd.max_file_size',
        'd.max_size_pex',
        'd.message',
        'd.name',
        'd.peer_exchange',
        'd.peers_accounted',
        'd.peers_complete',
        'd.peers_connected',
        'd.peers_max',
        'd.peers_min',
        'd.peers_not_connected',
        'd.priority',
        'd.priority_str',
        'd.ratio',
        'd.size_bytes',
        'd.size_chunks',
        'd.size_files',
        'd.size_pex',
        'd.skip.rate',
        'd.skip.total',
        'd.state',
        'd.state_changed',
        'd.state_counter',
        'd.tied_to_file',
        'd.timestamp.finished',
        'd.timestamp.started',
        'd.tracker_focus',
        'd.tracker_numwant',
        'd.tracker_size',
        'd.up.choke_heuristics',
        'd.up.choke_heuristics.leech',
        'd.up.choke_heuristics.seed',
        'd.up.rate',
        'd.up.total',
        'd.uploads_max',
        'd.uploads_min',
        'd.wanted_chunks'
    ];

    private const array FILE_COMMANDS = [
        'f.path',
        'f.size_bytes',
        'f.completed_chunks',
        'f.frozen_path',
        'f.is_create_queued',
        'f.is_created',
        'f.is_open',
        'f.is_resize_queued',
        'f.last_touched',
        'f.match_depth_next',
        'f.match_depth_prev',
        'f.offset',
        'f.path_depth',
        'f.prioritize_first',
        'f.prioritize_last',
        'f.priority',
        'f.range_first',
        'f.range_second',
        'f.size_chunks'
    ];

    public function __construct(private Rtorrent $rtorrent, private string $hash)
    {
    }

    /**
     * @return array<string, mixed> result of each d.* command
     */
    public function getTorrentInfo(): array
    {
        // Called directly: fails with a clear error when the hash is unknown.
        $info = ['d.hash' => $this->rtorrent->call('d.hash', [$this->hash])];

        foreach (self::DOWNLOAD_COMMANDS as $command) {
            $info[$command] = $this->call($command);
        }

        return $info;
    }

    /**
     * @return list<array<string, mixed>> result of each f.* command, for each file
     */
    public function getFilesInfo(): array
    {
        $commands = array_map(fn (string $command): string => $command.'=', self::FILE_COMMANDS);
        $files = $this->rtorrent->call('f.multicall', [$this->hash, '', ...$commands]);

        if (!is_array($files)) {
            throw new RpcException('Unexpected response of rtorrent to "f.multicall": a list was expected.');
        }

        // Empty for a magnet link, until its metadata is downloaded.
        $filesInfo = [];

        foreach ($files as $file) {
            if (!is_array($file) || count($file) !== count(self::FILE_COMMANDS)) {
                throw new RpcException('Unexpected response of rtorrent to "f.multicall": '.count(self::FILE_COMMANDS).' values were expected for each file.');
            }

            $filesInfo[] = array_combine(self::FILE_COMMANDS, array_values($file));
        }

        return $filesInfo;
    }

    private function call(string $method): mixed
    {
        try {
            return $this->rtorrent->call($method, [$this->hash]);
        } catch (FaultException $e) {
            return 'error: '.$e->getFaultString();
        }
    }
}
