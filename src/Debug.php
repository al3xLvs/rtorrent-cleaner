<?php

namespace Rtcleaner;

use Rtcleaner\Rpc\FaultException;

class Debug
{
    protected $hash;
    protected $rtorrent;

    public function __construct(Rtorrent $rtorrent, $hash)
    {
        $this->hash = $hash;
        $this->rtorrent = $rtorrent;
    }

    /**
     * Only getters: d.resume, d.save_full_session and d.save_resume were listed here, and
     * running debug resumed a stopped torrent and rewrote its session files.
     */
    public function getTorrentInfo()
    {
        return [
            // Called directly: fails with a clear error when the hash is unknown.
            'd.hash'                      => $this->rtorrent->call('d.hash', [$this->hash]),
            'd.accepting_seeders'         => $this->call('d.accepting_seeders'),
            'd.base_filename'             => $this->call('d.base_filename'),
            'd.base_path'                 => $this->call('d.base_path'),
            'd.bitfield'                  => $this->call('d.bitfield'),
            'd.bytes_done'                => $this->call('d.bytes_done'),
            'd.chunk_size'                => $this->call('d.chunk_size'),
            'd.chunks_hashed'             => $this->call('d.chunks_hashed'),
            'd.chunks_seen'               => $this->call('d.chunks_seen'),
            'd.complete'                  => $this->call('d.complete'),
            'd.completed_bytes'           => $this->call('d.completed_bytes'),
            'd.completed_chunks'          => $this->call('d.completed_chunks'),
            'd.connection_current'        => $this->call('d.connection_current'),
            'd.connection_leech'          => $this->call('d.connection_leech'),
            'd.connection_seed'           => $this->call('d.connection_seed'),
            'd.creation_date'             => $this->call('d.creation_date'),
            'd.custom1'                   => $this->call('d.custom1'),
            'd.custom2'                   => $this->call('d.custom2'),
            'd.custom3'                   => $this->call('d.custom3'),
            'd.custom4'                   => $this->call('d.custom4'),
            'd.custom5'                   => $this->call('d.custom5'),
            'd.directory'                 => $this->call('d.directory'),
            'd.directory_base'            => $this->call('d.directory_base'),
            'd.down.choke_heuristics'     => $this->call('d.down.choke_heuristics'),
            'd.down.rate'                 => $this->call('d.down.rate'),
            'd.down.total'                => $this->call('d.down.total'),
            'd.downloads_max'             => $this->call('d.downloads_max'),
            'd.downloads_min'             => $this->call('d.downloads_min'),
            'd.free_diskspace'            => $this->call('d.free_diskspace'),
            'd.group'                     => $this->call('d.group'),
            'd.group.name'                => $this->call('d.group.name'),
            'd.hashing'                   => $this->call('d.hashing'),
            'd.hashing_failed'            => $this->call('d.hashing_failed'),
            'd.ignore_commands'           => $this->call('d.ignore_commands'),
            'd.incomplete'                => $this->call('d.incomplete'),
            'd.is_active'                 => $this->call('d.is_active'),
            'd.is_hash_checked'           => $this->call('d.is_hash_checked'),
            'd.is_hash_checking'          => $this->call('d.is_hash_checking'),
            'd.is_meta'                   => $this->call('d.is_meta'),
            'd.is_multi_file'             => $this->call('d.is_multi_file'),
            'd.is_not_partially_done'     => $this->call('d.is_not_partially_done'),
            'd.is_open'                   => $this->call('d.is_open'),
            'd.is_partially_done'         => $this->call('d.is_partially_done'),
            'd.is_pex_active'             => $this->call('d.is_pex_active'),
            'd.is_private'                => $this->call('d.is_private'),
            'd.left_bytes'                => $this->call('d.left_bytes'),
            'd.load_date'                 => $this->call('d.load_date'),
            'd.local_id'                  => $this->call('d.local_id'),
            'd.local_id_html'             => $this->call('d.local_id_html'),
            'd.max_file_size'             => $this->call('d.max_file_size'),
            'd.max_size_pex'              => $this->call('d.max_size_pex'),
            'd.message'                   => $this->call('d.message'),
            'd.name'                      => $this->call('d.name'),
            'd.peer_exchange'             => $this->call('d.peer_exchange'),
            'd.peers_accounted'           => $this->call('d.peers_accounted'),
            'd.peers_complete'            => $this->call('d.peers_complete'),
            'd.peers_connected'           => $this->call('d.peers_connected'),
            'd.peers_max'                 => $this->call('d.peers_max'),
            'd.peers_min'                 => $this->call('d.peers_min'),
            'd.peers_not_connected'       => $this->call('d.peers_not_connected'),
            'd.priority'                  => $this->call('d.priority'),
            'd.priority_str'              => $this->call('d.priority_str'),
            'd.ratio'                     => $this->call('d.ratio'),
            'd.size_bytes'                => $this->call('d.size_bytes'),
            'd.size_chunks'               => $this->call('d.size_chunks'),
            'd.size_files'                => $this->call('d.size_files'),
            'd.size_pex'                  => $this->call('d.size_pex'),
            'd.skip.rate'                 => $this->call('d.skip.rate'),
            'd.skip.total'                => $this->call('d.skip.total'),
            'd.state'                     => $this->call('d.state'),
            'd.state_changed'             => $this->call('d.state_changed'),
            'd.state_counter'             => $this->call('d.state_counter'),
            'd.tied_to_file'              => $this->call('d.tied_to_file'),
            'd.timestamp.finished'        => $this->call('d.timestamp.finished'),
            'd.timestamp.started'         => $this->call('d.timestamp.started'),
            'd.tracker_focus'             => $this->call('d.tracker_focus'),
            'd.tracker_numwant'           => $this->call('d.tracker_numwant'),
            'd.tracker_size'              => $this->call('d.tracker_size'),
            'd.up.choke_heuristics'       => $this->call('d.up.choke_heuristics'),
            'd.up.choke_heuristics.leech' => $this->call('d.up.choke_heuristics.leech'),
            'd.up.choke_heuristics.seed'  => $this->call('d.up.choke_heuristics.seed'),
            'd.up.rate'                   => $this->call('d.up.rate'),
            'd.up.total'                  => $this->call('d.up.total'),
            'd.uploads_max'               => $this->call('d.uploads_max'),
            'd.uploads_min'               => $this->call('d.uploads_min'),
            'd.wanted_chunks'             => $this->call('d.wanted_chunks')
        ];
    }

    protected function call($method)
    {
        try {
            return $this->rtorrent->call($method, [$this->hash]);
        } catch (FaultException $e) {
            return 'error: '.$e->getFaultString();
        }
    }

    public function getFilesInfo()
    {
        $files = $this->rtorrent->call('f.multicall', [
            $this->hash, '',
            'f.path=',
            'f.size_bytes=',
            'f.completed_chunks=',
            'f.frozen_path=',
            'f.is_create_queued=',
            'f.is_created=',
            'f.is_open=',
            'f.is_resize_queued=',
            'f.last_touched=',
            'f.match_depth_next=',
            'f.match_depth_prev=',
            'f.offset=',
            'f.path_depth=',
            'f.prioritize_first=',
            'f.prioritize_last=',
            'f.priority=',
            'f.range_first=',
            'f.range_second=',
            'f.size_chunks='
        ]);

        // A magnet link has no file until its metadata is downloaded.
        $filesInfos = [];

        foreach ($files as $file) {
            $filesInfos[] = [
                'f.path'             => $file[0],
                'f.size_bytes'       => $file[1],
                'f.completed_chunks' => $file[2],
                'f.frozen_path'      => $file[3],
                'f.is_create_queued' => $file[4],
                'f.is_created'       => $file[5],
                'f.is_open'          => $file[6],
                'f.is_resize_queued' => $file[7],
                'f.last_touched'     => $file[8],
                'f.match_depth_next' => $file[9],
                'f.match_depth_prev' => $file[10],
                'f.offset'           => $file[11],
                'f.path_depth'       => $file[12],
                'f.prioritize_first' => $file[13],
                'f.prioritize_last'  => $file[14],
                'f.priority'         => $file[15],
                'f.range_first'      => $file[16],
                'f.range_second'     => $file[17],
                'f.size_chunks'      => $file[18]
            ];
        }

        return $filesInfos;
    }
}
